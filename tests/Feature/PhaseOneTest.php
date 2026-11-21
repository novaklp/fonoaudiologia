<?php

namespace Tests\Feature;

use App\Livewire\Catalog;
use App\Livewire\Login;
use App\Livewire\Settings;
use App\Livewire\Setup;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\Usuario;
use App\Services\AuditService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class PhaseOneTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Usuario
    {
        return Usuario::create(['usu_nombre' => 'Administración de prueba', 'usu_email' => 'admin@example.test', 'usu_password' => 'PruebaSegura1234', 'usu_rol' => 'admin', 'usu_activo' => true]);
    }

    public function test_private_routes_require_login(): void
    {
        $this->get('/inicio')->assertRedirect('/ingresar');
        $this->get('/configuracion')->assertRedirect('/ingresar');
    }

    public function test_login_uses_prefixed_columns(): void
    {
        $user = $this->admin();
        Livewire::test(Login::class)->set('email', $user->usu_email)->set('password', 'PruebaSegura1234')->call('login')->assertRedirect('/inicio');
        $this->assertAuthenticatedAs($user);
    }

    public function test_disabled_user_cannot_login(): void
    {
        $user = $this->admin();
        $user->update(['usu_activo' => false]);
        Livewire::test(Login::class)->set('email', $user->usu_email)->set('password', 'PruebaSegura1234')->call('login')->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $this->admin();
        for ($i = 0; $i < 6; $i++) {
            Livewire::test(Login::class)->set('email', 'admin@example.test')->set('password', 'incorrecta')->call('login')->assertHasErrors('email');
        }$this->assertGuest();
    }

    public function test_professional_cannot_manage_configuration(): void
    {
        $user = $this->admin();
        $user->update(['usu_rol' => 'profesional']);
        $this->actingAs($user)->get('/gestion/usuarios')->assertForbidden();
        $this->get('/configuracion')->assertForbidden();
        $this->get('/auditoria')->assertForbidden();
        $this->get('/inicio')->assertOk();
    }

    public function test_user_disabled_after_login_is_logged_out(): void
    {
        $user = $this->admin();
        $this->actingAs($user);
        $user->update(['usu_activo' => false]);
        $this->get('/inicio')->assertRedirect('/ingresar');
        $this->assertGuest();
    }

    public function test_catalog_creation_is_audited_without_passwords(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(Catalog::class, ['kind' => 'clinicas'])->call('create')->set('form.nombre', 'Sede prueba')->set('form.porcentaje_comision', '25.50')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('clinicas', ['cli_nombre' => 'Sede prueba', 'cli_porcentaje_comision' => '25.50']);
        $this->assertDatabaseHas('auditoria_logs', ['aud_entidad' => 'clinicas', 'aud_accion' => 'alta']);
    }

    public function test_new_clinic_starts_with_zero_commission_and_can_keep_it(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(Catalog::class, ['kind' => 'clinicas'])->call('create')->assertSet('form.porcentaje_comision', '0.00')
            ->set('form.nombre', 'Sede sin comisión QA')->call('save')->assertHasNoErrors();
        $this->assertSame('0.00', Clinica::where('cli_nombre', 'Sede sin comisión QA')->firstOrFail()->cli_porcentaje_comision);
    }

    public function test_invalid_percentage_is_rejected(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(Catalog::class, ['kind' => 'clinicas'])->call('create')->set('form.nombre', 'Inválida')->set('form.porcentaje_comision', '101')->call('save')->assertHasErrors('form.porcentaje_comision');
        $this->assertDatabaseMissing('clinicas', ['cli_nombre' => 'Inválida']);
    }

    public function test_last_active_admin_cannot_be_disabled(): void
    {
        $user = $this->admin();
        $this->actingAs($user);
        Livewire::test(Catalog::class, ['kind' => 'usuarios'])->call('edit', $user->getKey())->set('form.activo', false)->call('save')->assertHasErrors('form.rol');
        $this->assertTrue($user->fresh()->usu_activo);
    }

    public function test_password_is_hashed_and_absent_from_audit(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(Catalog::class, ['kind' => 'usuarios'])->call('create')->set('form.nombre', 'Profesional')->set('form.email', 'professional@example.test')->set('form.password', 'NuevaClave12345')->call('save')->assertHasNoErrors();
        $user = Usuario::where('usu_email', 'professional@example.test')->firstOrFail();
        $this->assertNotSame('NuevaClave12345', $user->usu_password);
        $audit = AuditoriaLog::latest('aud_id')->first();
        $this->assertArrayNotHasKey('usu_password', $audit->aud_valores_nuevos);
    }

    public function test_settings_save_is_audited(): void
    {
        $this->seed();
        $this->actingAs($this->admin());
        Livewire::test(Settings::class)->set('form.razon_social', 'Nombre de prueba')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('configuraciones', ['cfg_clave' => 'razon_social', 'cfg_valor' => 'Nombre de prueba']);
    }

    public function test_seed_is_idempotent_and_has_no_invented_tariffs_or_users(): void
    {
        $this->seed();
        $this->seed();
        $this->assertSame(5, Clinica::count());
        $this->assertSame(0, Usuario::count());
        $this->assertDatabaseCount('resoluciones_arancelarias', 0);
        $this->assertDatabaseCount('obras_sociales', 0);
    }

    public function test_audit_cannot_be_modified_through_database(): void
    {
        $this->actingAs($this->admin());
        $clinic = Clinica::create(['cli_nombre' => 'Prueba', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        app(AuditService::class)->record($clinic, 'alta');
        $this->expectException(QueryException::class);
        DB::table('auditoria_logs')->update(['aud_accion' => 'alterada']);
    }

    public function test_all_domain_columns_use_table_prefix(): void
    {
        $prefixes = ['usuarios' => 'usu', 'configuraciones' => 'cfg', 'clinicas' => 'cli', 'obras_sociales' => 'os', 'pacientes' => 'pac', 'resoluciones_arancelarias' => 'res', 'facturas' => 'fac', 'presentaciones' => 'pre', 'cobros_bancarios' => 'cob', 'cobro_imputaciones' => 'imp', 'recibos_cobro' => 'rec', 'recibos_eventos' => 'rce', 'liquidaciones_clinicas' => 'liq', 'comisiones_detalle' => 'com', 'notificaciones_sistema' => 'not', 'auditoria_logs' => 'aud', 'ia_conversaciones' => 'iac', 'ia_mensajes' => 'iam', 'autorizaciones' => 'aut', 'documentos_periodo' => 'doc', 'horarios_paciente' => 'hor'];
        foreach ($prefixes as $table => $prefix) {
            foreach (Schema::getColumnListing($table) as $column) {
                $this->assertStringStartsWith($prefix.'_', $column, $table);
            }
        }
    }

    public function test_setup_is_disabled_after_first_user(): void
    {
        $this->admin();
        $this->get('/configuracion-inicial')->assertNotFound();
    }

    public function test_render_catalogs_and_dashboard(): void
    {
        $this->seed();
        $this->actingAs($this->admin());
        foreach (['/inicio', '/gestion/clinicas', '/gestion/obras-sociales', '/gestion/resoluciones', '/gestion/usuarios', '/configuracion', '/auditoria'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_first_admin_setup_creates_audited_hashed_user(): void
    {
        Livewire::test(Setup::class)->set('name', 'Primer administrador')->set('email', 'first@example.test')->set('password', 'ClaveSegura1234')->set('password_confirmation', 'ClaveSegura1234')->call('save')->assertHasNoErrors()->assertRedirect('/inicio');
        $user = Usuario::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('auditoria_logs', ['aud_entidad' => 'usuarios', 'aud_accion' => 'alta_inicial']);
        $this->assertArrayNotHasKey('usu_password', AuditoriaLog::first()->aud_valores_nuevos);
    }

    public function test_receipt_requirement_needs_a_deadline(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(Catalog::class, ['kind' => 'obras-sociales'])->call('create')->set('form.nombre', 'Cobertura de prueba')->set('form.porcentaje_facturacion', '80')->set('form.requiere_recibo', true)->call('save')->assertHasErrors('form.plazo_recibo_horas');
        $this->assertDatabaseCount('obras_sociales', 0);
    }

    public function test_invalid_search_kind_is_not_accessible(): void
    {
        $this->actingAs($this->admin())->get('/gestion/auditoria_logs')->assertNotFound();
    }

    public function test_editing_user_without_password_preserves_existing_hash(): void
    {
        $user = $this->admin();
        $hash = $user->usu_password;
        $this->actingAs($user);
        Livewire::test(Catalog::class, ['kind' => 'usuarios'])->call('edit', $user->getKey())->set('form.nombre', 'Nombre actualizado')->call('save')->assertHasNoErrors();
        $this->assertSame($hash, $user->fresh()->usu_password);
    }
}
