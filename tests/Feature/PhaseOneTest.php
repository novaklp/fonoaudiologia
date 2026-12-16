<?php

namespace Tests\Feature;

use App\Livewire\Catalog;
use App\Livewire\Login;
use App\Livewire\Settings;
use App\Livewire\Setup;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\ResolucionArancelaria;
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

    public function test_own_clinic_requires_zero_commission_and_rejects_case_insensitive_duplicates(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Catalog::class, ['kind' => 'clinicas'])
            ->call('create')
            ->set('form.nombre', '  Consultorio Propio QA  ')
            ->set('form.porcentaje_comision', '25.00')
            ->set('form.es_propio', true)
            ->assertSet('form.porcentaje_comision', '0.00')
            ->set('form.porcentaje_comision', '15.00')
            ->call('save')
            ->assertHasErrors('form.porcentaje_comision')
            ->set('form.porcentaje_comision', '0.00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('clinicas', [
            'cli_nombre' => 'Consultorio Propio QA',
            'cli_es_propio' => true,
            'cli_porcentaje_comision' => '0.00',
        ]);

        Livewire::test(Catalog::class, ['kind' => 'clinicas'])
            ->call('create')
            ->set('form.nombre', '  consultorio propio qa ')
            ->set('form.porcentaje_comision', '0.00')
            ->call('save')
            ->assertHasErrors('form.nombre');
    }

    public function test_resolution_preloads_period_orders_chronologically_and_warns_when_referenced_by_invoices(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $now = now(config('consultorio.timezone'));

        Livewire::test(Catalog::class, ['kind' => 'resoluciones'])
            ->call('create')
            ->assertSet('form.anio', (string) $now->year)
            ->assertSet('form.mes', (string) $now->month)
            ->set('form.codigo', ' RES-2026-06 ')
            ->set('form.anio', '2026')
            ->set('form.mes', '6')
            ->set('form.valor_sesion', '25000.00')
            ->set('form.vigente_desde', '2026-06-01')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::test(Catalog::class, ['kind' => 'resoluciones'])
            ->call('create')
            ->set('form.codigo', 'res-2026-06')
            ->set('form.anio', '2026')
            ->set('form.mes', '6')
            ->set('form.valor_sesion', '26000.00')
            ->set('form.vigente_desde', '2026-06-01')
            ->call('save')
            ->assertHasErrors('form.codigo');

        Livewire::test(Catalog::class, ['kind' => 'resoluciones'])
            ->call('create')
            ->set('form.codigo', 'RES-2025-11')
            ->set('form.anio', '2025')
            ->set('form.mes', '11')
            ->set('form.valor_sesion', '20000.00')
            ->set('form.vigente_desde', '2025-11-01')
            ->call('save')
            ->assertHasNoErrors();

        $res2026 = ResolucionArancelaria::where('res_codigo', 'RES-2026-06')->firstOrFail();

        Livewire::test(Catalog::class, ['kind' => 'resoluciones'])
            ->assertSeeInOrder(['RES-2026-06', 'RES-2025-11']);

        $clinic = Clinica::create(['cli_nombre' => 'Sede Res QA', 'cli_porcentaje_comision' => '0.00', 'cli_es_propio' => true]);
        $coverage = ObraSocial::create(['os_nombre' => 'OS Res QA', 'os_porcentaje_facturacion' => '100.00', 'os_requiere_recibo' => false]);
        $invoice = Factura::create([
            'fac_cli_id' => $clinic->cli_id,
            'fac_os_id' => $coverage->os_id,
            'fac_res_id' => $res2026->res_id,
            'fac_usu_id' => $admin->usu_id,
            'fac_tipo' => 'FC',
            'fac_punto_venta' => '00001',
            'fac_numero' => '00000777',
            'fac_fecha_emision' => '2026-06-15',
            'fac_periodo' => '2026-06',
            'fac_sesiones' => 4,
            'fac_valor_unitario' => '25000.00',
            'fac_porcentaje_aplicado' => '100.00',
            'fac_importe_bruto' => '100000.00',
            'fac_descripcion' => 'ETP Institucional QA',
            'fac_estado' => 'emitida',
            'fac_es_institucional' => true,
            'fac_contexto' => ['resolucion_valor_sesion' => '25000.00'],
        ]);

        Livewire::test(Catalog::class, ['kind' => 'resoluciones'])
            ->call('edit', $res2026->res_id)
            ->assertSet('referencedInvoicesCount', 1)
            ->assertSee('Resolución referenciada por 1 factura')
            ->set('form.valor_sesion', '28000.00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('28000.00', $res2026->fresh()->res_valor_sesion);
        $this->assertSame('100000.00', $invoice->fresh()->fac_importe_bruto);
        $this->assertSame('25000.00', $invoice->fresh()->fac_contexto['resolucion_valor_sesion']);
    }

    public function test_users_catalog_searches_by_email_displays_readable_role_and_clears_filters(): void
    {
        $admin = $this->admin();
        $pro = Usuario::create([
            'usu_nombre' => 'Fonoaudióloga QA',
            'usu_email' => 'fono.busqueda@example.test',
            'usu_password' => 'ClaveSegura12345',
            'usu_rol' => 'profesional',
            'usu_activo' => true,
        ]);
        $this->actingAs($admin);

        Livewire::test(Catalog::class, ['kind' => 'usuarios'])
            ->assertSee('Administrador')
            ->assertSee('Profesional')
            ->set('search', 'fono.busqueda@example.test')
            ->assertSee($pro->usu_nombre)
            ->assertDontSee($admin->usu_nombre)
            ->set('search', 'sin-coincidencia-xyz')
            ->assertSee('Limpiar filtros')
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSee($admin->usu_nombre);
    }
}
