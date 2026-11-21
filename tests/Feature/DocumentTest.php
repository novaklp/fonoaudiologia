<?php

namespace Tests\Feature;

use App\Livewire\DocumentDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\DocumentoPeriodo;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\PrivateMedia;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\AuthorizationService;
use App\Services\DocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        Storage::fake('document_uploads');
    }

    private function fixture(): array
    {
        $user = Usuario::create(['usu_nombre' => 'Archivos QA', 'usu_email' => 'archivos@example.test', 'usu_password' => 'PruebaArchivos123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $clinic = Clinica::create(['cli_nombre' => 'Sede archivos QA', 'cli_porcentaje_comision' => '0', 'cli_es_propio' => true]);
        $os = ObraSocial::create(['os_nombre' => 'Cobertura archivos QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $patient = Paciente::create(['pac_codigo' => 'DOC-QA-1', 'pac_nombre_completo' => 'Paciente documentos QA', 'pac_dni' => '81000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);
        $other = $patient->replicate();
        $other->fill(['pac_codigo' => 'DOC-QA-2', 'pac_dni' => '81000002'])->save();
        $auth = app(AuthorizationService::class)->save($patient->pac_id, null, ['number' => 'AUT-DOC-QA', 'coverage_id' => $os->os_id, 'from' => '2026-01-01', 'to' => '2026-12-31', 'service' => 'Fonoaudiología', 'sessions' => 2, 'unit' => 'semana', 'confirm' => true]);

        return [$patient, $other, $auth, $os, $user];
    }

    private function upload(Paciente $patient, array $data = [], ?UploadedFile $file = null, ?string $token = null): DocumentoPeriodo
    {
        return app(DocumentService::class)->upload($patient->pac_id, array_replace(['type' => 'asistencia', 'period' => '2026-11', 'authorization_id' => '', 'notes' => 'Planilla ficticia'], $data), $file ?? UploadedFile::fake()->image('Planilla QA.jpg', 8, 8), $token ?? (string) Str::uuid());
    }

    private function rejected(callable $action, string $key): void
    {
        $docs = DocumentoPeriodo::count();
        $media = PrivateMedia::count();
        $files = Storage::disk('documents')->allFiles();
        try {
            $action();
            $this->fail('Debe rechazar '.$key);
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($key, $error->errors());
        }
        $this->assertDatabaseCount('documentos_periodo', $docs);
        $this->assertDatabaseCount('media', $media);
        $this->assertSame($files, Storage::disk('documents')->allFiles());
    }

    public function test_treatment_report_uses_private_period_document_flow_and_professional_read_only_access(): void
    {
        [$patient, $other, $authorization, , $user] = $this->fixture();
        $report = $this->upload($patient, ['type' => 'informe', 'period' => '2026-07', 'authorization_id' => (string) $authorization->aut_id], UploadedFile::fake()->image('Informe tratamiento QA.png'));
        $this->assertSame('informe', $report->doc_tipo);
        $this->assertSame('2026-07', $report->doc_periodo);
        $this->assertSame($authorization->aut_id, $report->doc_aut_id);
        $this->get(route('documents.file', [$patient->pac_id, $report->doc_id, 'download' => 1]))->assertDownload('Informe tratamiento QA.png')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->get(route('documents.file', [$other->pac_id, $report->doc_id]))->assertNotFound();
        $this->rejected(fn () => $this->upload($other, ['type' => 'informe', 'period' => '2026-07', 'authorization_id' => $authorization->aut_id]), 'authorization_id');
        Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->set('type', 'informe')->set('period', '2026-07')->assertSee('Informe tratamiento QA.png')->set('period', '2026-12')->assertDontSee('Informe tratamiento QA.png');
        $user->update(['usu_rol' => 'profesional']);
        Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->set('type', 'informe')->assertSee('Informe tratamiento QA.png')->call('create')->assertForbidden();
        $this->get(route('documents.file', [$patient->pac_id, $report->doc_id]))->assertOk();
    }

    public function test_guest_cannot_view_patient_files_or_download(): void
    {
        $this->get('/pacientes/1/documentos')->assertRedirect('/ingresar');
        $this->get('/pacientes/1/documentos/1/archivo')->assertRedirect('/ingresar');
    }

    public function test_upload_preserves_private_original_and_records_audit_and_context(): void
    {
        [$patient,,,$os] = $this->fixture();
        $file = UploadedFile::fake()->image('Planilla QA.png', 8, 8);
        $bytes = file_get_contents($file->getRealPath());
        $doc = $this->upload($patient, [], $file);
        $media = $doc->getFirstMedia('original');
        $this->assertSame('documents', $media->disk);
        $this->assertSame('image/png', $media->mime_type);
        $this->assertSame($bytes, Storage::disk('documents')->get($doc->doc_ruta_privada));
        $this->assertSame(hash('sha256', $bytes), $doc->doc_sha256);
        $this->assertSame($os->os_nombre, $doc->doc_contexto['obra_social']);
        $this->assertStringNotContainsString('Planilla', $media->file_name);
        $this->assertSame(route('documents.file', [$patient->pac_id, $doc->doc_id]), $media->getUrl());
        $this->assertDatabaseHas('auditoria_logs', ['aud_entidad' => 'documentos_periodo', 'aud_entidad_id' => $doc->doc_id, 'aud_accion' => 'carga_documento']);
        $this->get('/storage/'.$doc->doc_ruta_privada)->assertForbidden();
    }

    public function test_monthly_document_requires_real_period_and_own_authorization(): void
    {
        [$patient,$other,$auth] = $this->fixture();
        $this->rejected(fn () => $this->upload($patient, ['period' => '']), 'period');
        $this->rejected(fn () => $this->upload($patient, ['period' => '2026-13']), 'period');
        $this->rejected(fn () => $this->upload($other, ['authorization_id' => $auth->aut_id]), 'authorization_id');
    }

    public function test_authorization_original_is_shared_by_months_without_duplicate_files(): void
    {
        [$patient,,$auth] = $this->fixture();
        $this->rejected(fn () => $this->upload($patient, ['type' => 'autorizacion']), 'authorization_id');
        $doc = $this->upload($patient, ['type' => 'autorizacion', 'authorization_id' => $auth->aut_id]);
        $this->assertNull($doc->doc_periodo);
        foreach (['2026-01', '2026-06', '2026-12'] as $period) {
            Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->set('period', $period)->assertSee('Planilla QA.jpg');
        }
        Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->set('period', '2027-01')->assertDontSee('Planilla QA.jpg');
        $this->assertDatabaseCount('documentos_periodo', 1);
        $this->assertCount(1, Storage::disk('documents')->allFiles());
    }

    public function test_original_can_be_attached_before_authorization_human_validation(): void
    {
        [$patient,,$auth] = $this->fixture();
        $auth->update(['aut_estado' => 'pendiente_validacion', 'aut_datos_confirmados' => null]);
        $doc = $this->upload($patient, ['type' => 'autorizacion', 'authorization_id' => $auth->aut_id]);
        $this->assertSame('pendiente_validacion', $auth->fresh()->aut_estado);
        $this->assertSame($auth->aut_id, $doc->doc_aut_id);
    }

    public function test_retried_submission_is_idempotent_but_new_submission_keeps_both_originals(): void
    {
        [$patient] = $this->fixture();
        $file = UploadedFile::fake()->image('Planilla QA.jpg', 8, 8);
        $token = (string) Str::uuid();
        $first = $this->upload($patient, [], $file, $token);
        $second = $this->upload($patient, [], $file, $token);
        $this->assertSame($first->doc_id, $second->doc_id);
        $this->assertDatabaseCount('media', 1);
        $this->assertSame(1, AuditoriaLog::where('aud_entidad', 'documentos_periodo')->count());
        $this->rejected(fn () => $this->upload($patient, ['period' => '2026-12'], $file, $token), 'record');
        $this->upload($patient, [], $file);
        $this->assertDatabaseCount('documentos_periodo', 2);
        $this->assertCount(2, Storage::disk('documents')->allFiles());
    }

    public function test_rollback_removes_only_failed_upload_and_keeps_existing_file(): void
    {
        [$patient] = $this->fixture();
        $existing = $this->upload($patient);
        $before = Storage::disk('documents')->allFiles();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Fallo QA de auditoría'));
        try {
            $this->upload($patient);
            $this->fail('Debe fallar');
        } catch (\RuntimeException $e) {
            $this->assertSame('Fallo QA de auditoría', $e->getMessage());
        }
        $this->assertDatabaseCount('documentos_periodo', 1);
        $this->assertDatabaseCount('media', 1);
        $this->assertSame($before, Storage::disk('documents')->allFiles());
        Storage::disk('documents')->assertExists($existing->doc_ruta_privada);
    }

    public function test_copy_failure_does_not_leave_document_or_audit(): void
    {
        [$patient] = $this->fixture();
        $before = AuditoriaLog::count();
        $this->mock(Filesystem::class)->shouldReceive('add')->once()->andThrow(new \RuntimeException('Fallo QA de disco'));
        try {
            $this->upload($patient);
            $this->fail('Debe fallar');
        } catch (\RuntimeException $e) {
            $this->assertSame('Fallo QA de disco', $e->getMessage());
        }
        $this->assertDatabaseCount('documentos_periodo', 0);
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('auditoria_logs', $before);
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }

    public function test_preview_and_download_are_private_with_original_bytes_and_scope(): void
    {
        [$patient,$other] = $this->fixture();
        $doc = $this->upload($patient);
        $url = route('documents.file', [$patient->pac_id, $doc->doc_id]);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $download = $this->get($url.'?download=1')->assertOk()->assertDownload('Planilla QA.jpg');
        $this->assertSame($doc->doc_sha256, hash_file('sha256', $download->baseResponse->getFile()->getPathname()));
        $this->get(route('documents.file', [$other->pac_id, $doc->doc_id]))->assertNotFound();
        Livewire::test(DocumentDirectory::class, ['patientId' => $other->pac_id])->call('show', $doc->doc_id)->assertNotFound();
    }

    public function test_modified_or_missing_original_is_never_served(): void
    {
        [$patient] = $this->fixture();
        $doc = $this->upload($patient);
        $url = route('documents.file', [$patient->pac_id, $doc->doc_id]);
        Storage::disk('documents')->put($doc->doc_ruta_privada, 'Contenido alterado');
        $this->get($url)->assertStatus(409);
        Storage::disk('documents')->delete($doc->doc_ruta_privada);
        $this->get($url)->assertNotFound();
    }

    public function test_professional_can_view_and_download_but_cannot_upload_or_delete(): void
    {
        [$patient] = $this->fixture();
        $doc = $this->upload($patient);
        $prof = Usuario::create(['usu_nombre' => 'Profesional archivos QA', 'usu_email' => 'prof-doc@example.test', 'usu_password' => 'PruebaArchivos123!', 'usu_rol' => 'profesional', 'usu_activo' => true]);
        $this->actingAs($prof);
        $this->get('/pacientes/'.$patient->pac_id.'/documentos')->assertOk()->assertDontSee('＋ Adjuntar documento');
        $this->get(route('documents.file', [$patient->pac_id, $doc->doc_id]))->assertOk();
        Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->call('show', $doc->doc_id)->assertSee('Huella del original');
        Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->call('create')->assertForbidden();
        Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->call('save')->assertForbidden();
        $this->assertFalse($prof->can('delete', $doc));
    }

    public function test_historical_document_context_does_not_change_with_patient_or_catalog(): void
    {
        [$patient,,,$os] = $this->fixture();
        $doc = $this->upload($patient);
        $os->update(['os_nombre' => 'Nombre posterior']);
        $patient->update(['pac_nombre_completo' => 'Nombre actualizado']);
        $this->assertSame('Cobertura archivos QA', $doc->fresh()->doc_contexto['obra_social']);
        Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->call('show', $doc->doc_id)->assertSee('Paciente documentos QA')->assertSee('Cobertura archivos QA')->assertSee('Carga de documento');
    }

    public function test_livewire_validation_then_success_clears_errors_and_shows_original(): void
    {
        [$patient] = $this->fixture();
        Livewire::test(DocumentDirectory::class, ['patientId' => $patient->pac_id])->call('create')->call('save')->assertHasErrors('form.file')
            ->set('form.period', '2026-11')->set('file', UploadedFile::fake()->image('Planilla QA.jpg', 8, 8))->call('save')->assertHasNoErrors()->assertSet('showDetails', true)->assertSee('Planilla QA.jpg');
    }
}
