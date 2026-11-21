<?php

namespace Tests\Feature;

use App\Livewire\CommissionDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\LiquidacionClinica;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\CommissionAttachmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CommissionAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        Storage::fake('documents');
        $admin = Usuario::create(['usu_nombre' => 'Rendición adjuntos QA', 'usu_email' => 'rendicion-archivos@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($admin);
        $clinic = Clinica::create(['cli_nombre' => 'Sede adjuntos QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $settlement = LiquidacionClinica::create(['liq_cli_id' => $clinic->cli_id, 'liq_fecha_rendicion' => '2026-01-25', 'liq_monto_entregado' => '25.00', 'liq_ioma_incluido' => '0.00', 'liq_particulares_incluido' => '0.00']);

        return [$settlement, $admin];
    }

    public function test_private_original_idempotency_scope_integrity_and_professional_download(): void
    {
        [$settlement, $admin] = $this->fixture();
        $before = $settlement->fresh()->getAttributes();
        $file = UploadedFile::fake()->image('Rendicion QA.png');
        $token = (string) Str::uuid();
        $service = app(CommissionAttachmentService::class);
        $media = $service->attach($settlement->liq_id, $file, $token);
        $this->assertSame($media->id, $service->attach($settlement->liq_id, $file, $token)->id);
        $this->assertSame(1, AuditoriaLog::where('aud_accion', 'adjunto_rendicion')->count());
        $this->assertSame($before, $settlement->fresh()->getAttributes());
        $this->get($media->getUrl().'?download=1')->assertDownload('Rendicion QA.png')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $other = $settlement->replicate();
        $other->save();
        $this->get(route('commissions.file', [$other->liq_id, $media->id]))->assertNotFound();
        $admin->update(['usu_rol' => 'profesional']);
        $this->get($media->getUrl())->assertOk();
        Storage::disk('documents')->put($media->getPathRelativeToRoot(), 'alterado');
        $this->get($media->getUrl())->assertStatus(409);
        Storage::disk('documents')->delete($media->getPathRelativeToRoot());
        $this->get($media->getUrl())->assertNotFound();
    }

    public function test_professional_cannot_attach_and_guests_cannot_download(): void
    {
        [$settlement, $admin] = $this->fixture();
        $media = app(CommissionAttachmentService::class)->attach($settlement->liq_id, UploadedFile::fake()->image('Prueba.png'), (string) Str::uuid());
        $admin->update(['usu_rol' => 'profesional']);
        try {
            app(CommissionAttachmentService::class)->attach($settlement->liq_id, UploadedFile::fake()->image('Otro.png'), (string) Str::uuid());
            $this->fail('Debe rechazar carga profesional');
        } catch (AuthorizationException) {
            $this->assertSame(1, $settlement->media()->count());
        }
        auth()->logout();
        $this->get($media->getUrl())->assertRedirect('/ingresar');
    }

    public function test_token_content_change_rejected_and_audit_failure_compensates_only_new_original(): void
    {
        [$settlement] = $this->fixture();
        $service = app(CommissionAttachmentService::class);
        $token = (string) Str::uuid();
        $service->attach($settlement->liq_id, UploadedFile::fake()->image('Primero.png'), $token);
        $files = Storage::disk('documents')->allFiles();
        try {
            $service->attach($settlement->liq_id, UploadedFile::fake()->image('Distinto.png'), $token);
            $this->fail('Debe rechazar cambio');
        } catch (ValidationException) {
            $this->assertSame($files, Storage::disk('documents')->allFiles());
        }
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo auditoría QA'));
        try {
            $service->attach($settlement->liq_id, UploadedFile::fake()->image('Segundo.png'), (string) Str::uuid());
            $this->fail('Debe revertir');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo auditoría QA', $error->getMessage());
        }
        $this->assertSame($files, Storage::disk('documents')->allFiles());
        $this->assertSame(1, $settlement->media()->count());
    }

    public function test_directory_filters_detail_and_upload_are_authorized_and_persisted(): void
    {
        $this->get('/comisiones')->assertRedirect('/ingresar');
        [$settlement, $admin] = $this->fixture();
        $this->get('/comisiones')->assertOk();
        Livewire::test(CommissionDirectory::class)->call('show', $settlement->liq_id)->assertSee('Sin detalles asociados.')
            ->call('attach')->assertHasErrors('attachmentForm.file')->set('attachment', UploadedFile::fake()->image('Constancia QA.png'))
            ->call('attach')->assertHasNoErrors()->assertSee('Constancia QA.png');
        Livewire::test(CommissionDirectory::class)->set('period', '2026-02')->assertViewHas('rows', fn ($rows) => $rows->total() === 0)
            ->call('clearFilters')->assertViewHas('rows', fn ($rows) => $rows->total() === 1)
            ->set('clinic', 'incorrecto')->assertHasErrors('clinic')->assertViewHas('rows', fn ($rows) => $rows->total() === 0);
        $admin->update(['usu_rol' => 'profesional']);
        Livewire::test(CommissionDirectory::class)->call('show', $settlement->liq_id)->assertSee('Constancia QA.png')->assertDontSee('Conservar comprobante')->call('attach')->assertForbidden();
    }
}
