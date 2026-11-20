<?php

namespace Tests\Feature;

use App\Livewire\ReceiptDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\CollectionService;
use App\Services\DocumentUploadValidator;
use App\Services\ExactDecimal;
use App\Services\InvoiceService;
use App\Services\ReceiptAttachmentService;
use App\Services\ReceiptUploadValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private array $tempFiles = [];

    private int $number = 0;

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function word(array $changes = [], string $name = 'Recibo QA.docx'): UploadedFile
    {
        $parts = [
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
            'word/document.xml' => '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>RECIBO FICTICIO QA. Sin validez contable.</w:t></w:r></w:p></w:body></w:document>',
        ];
        $path = tempnam(sys_get_temp_dir(), 'rec-');
        $this->tempFiles[] = $path;
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach (array_replace($parts, $changes) as $key => $value) {
            if ($value !== null) {
                $zip->addFromString($key, $value);
            }
        }
        $zip->close();

        return UploadedFile::fake()->createWithContent($name, file_get_contents($path));
    }

    private function fixture(): array
    {
        $user = Usuario::firstOrCreate(['usu_email' => 'adjuntos-recibo@example.test'], ['usu_nombre' => 'Adjuntos recibo QA', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $os = ObraSocial::firstOrCreate(['os_nombre' => 'Cobertura adjuntos recibo QA'], ['os_requiere_recibo' => true, 'os_plazo_recibo_horas' => 48, 'os_porcentaje_facturacion' => '100']);
        $clinic = Clinica::firstOrCreate(['cli_nombre' => 'Sede adjuntos recibo QA'], ['cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $p = Paciente::firstOrCreate(['pac_dni' => '97000001'], ['pac_codigo' => 'ADJ-REC-QA', 'pac_nombre_completo' => 'Paciente adjuntos recibo QA', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);
        $number = (string) ++$this->number;
        $f = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $p->pac_id, 'clinic_id' => $clinic->cli_id, 'coverage_id' => $os->os_id, 'point' => '1', 'number' => $number, 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '100.30', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Prestaciones ficticias QA'], (string) Str::uuid());
        $b = app(CollectionService::class)->register(['coverage_id' => $os->os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-23T14:30', 'op' => 'ADJ-REC-'.$number, 'gross' => '100.30', 'withheld' => '0', 'net' => '100.30'], (string) Str::uuid());
        app(CollectionService::class)->allocate($b->cob_id, [['invoice_id' => $f->fac_id]], (string) Str::uuid());

        return [ReciboCobro::where('rec_fac_id', $f->fac_id)->firstOrFail(), $f, $b, $user];
    }

    public function test_docx_preserves_original_download_privacy_idempotency_and_financial_state(): void
    {
        Storage::fake('documents');
        [$task,$invoice,$bank] = $this->fixture();
        $before = $task->getAttributes();
        $file = $this->word();
        $bytes = file_get_contents($file->getRealPath());
        $token = (string) Str::uuid();
        $service = app(ReceiptAttachmentService::class);
        $media = $service->attach($task->rec_id, $file, $token);
        $logs = AuditoriaLog::count();
        $this->assertSame($media->id, $service->attach($task->rec_id, $file, $token)->id);
        $this->assertSame($logs, AuditoriaLog::count());
        $this->assertSame($bytes, Storage::disk('documents')->get($media->getPathRelativeToRoot()));
        $response = $this->get($media->getUrl());
        $response->assertOk()->assertDownload('Recibo QA.docx')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertSame($bytes, $response->streamedContent());
        $this->assertSame($before, $task->fresh()->getAttributes());
        $this->assertSame('cobrada', $invoice->fresh()->fac_estado);
        $this->assertSame(10030, ExactDecimal::minor((string) $bank->imputaciones()->sum('imp_monto_asignado')));
    }

    public function test_additional_originals_and_reused_token_with_different_content_are_distinct(): void
    {
        Storage::fake('documents');
        [$task] = $this->fixture();
        $service = app(ReceiptAttachmentService::class);
        $token = (string) Str::uuid();
        $first = $service->attach($task->rec_id, $this->word(), $token);
        try {
            $service->attach($task->rec_id, $this->word(['word/document.xml' => '<document/>']), $token);
            $this->fail('Debe rechazar archivo inválido');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
        try {
            $service->attach($task->rec_id, $this->word([], 'Otro nombre.docx'), $token);
            $this->fail('Debe rechazar reuso');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
        $second = $service->attach($task->rec_id, UploadedFile::fake()->image('Constancia QA.png'), (string) Str::uuid());
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, $task->media()->count());
        $this->get($second->getUrl())->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_ownership_professional_permissions_integrity_and_missing_file(): void
    {
        Storage::fake('documents');
        [$task,,,$user] = $this->fixture();
        [$other] = $this->fixture();
        $media = app(ReceiptAttachmentService::class)->attach($task->rec_id, $this->word(), (string) Str::uuid());
        $this->get(route('receipts.file', ['receiptId' => $other->rec_id, 'mediaId' => $media->id]))->assertNotFound();
        $user->update(['usu_rol' => 'profesional']);
        $this->actingAs($user);
        $this->get($media->getUrl())->assertOk();
        Livewire::test(ReceiptDirectory::class)->call('show', $task->rec_id)->assertSee('Recibo QA.docx')->assertDontSee('Conservar archivo del recibo')->call('attach')->assertForbidden();
        try {
            app(ReceiptAttachmentService::class)->attach($task->rec_id, $this->word(), (string) Str::uuid());
            $this->fail('Debe negar carga');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }
        Storage::disk('documents')->put($media->getPathRelativeToRoot(), 'alterado');
        $this->get($media->getUrl())->assertStatus(409);
        Storage::disk('documents')->delete($media->getPathRelativeToRoot());
        $this->get($media->getUrl())->assertNotFound();

    }

    public function test_guest_cannot_download_private_receipt(): void
    {
        Storage::fake('documents');
        [$task] = $this->fixture();
        $media = app(ReceiptAttachmentService::class)->attach($task->rec_id, $this->word(), (string) Str::uuid());
        auth()->logout();
        $this->get($media->getUrl())->assertRedirect('/ingresar');
    }

    public function test_audit_failure_removes_only_new_uuid_directory_and_preserves_previous_original(): void
    {
        Storage::fake('documents');
        [$task] = $this->fixture();
        $service = app(ReceiptAttachmentService::class);
        $service->attach($task->rec_id, $this->word(), (string) Str::uuid());
        $files = Storage::disk('documents')->allFiles();
        $directories = Storage::disk('documents')->allDirectories();
        $logs = AuditoriaLog::count();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Fallo de auditoría QA'));
        try {
            $service->attach($task->rec_id, UploadedFile::fake()->image('Otro QA.png'), (string) Str::uuid());
            $this->fail('Debe revertir');
        } catch (\RuntimeException $e) {
            $this->assertSame('Fallo de auditoría QA', $e->getMessage());
        }
        $this->assertSame($files, Storage::disk('documents')->allFiles());
        $this->assertSame($directories, Storage::disk('documents')->allDirectories());
        $this->assertSame(1, $task->media()->count());
        $this->assertSame($logs, AuditoriaLog::count());
    }

    public function test_malformed_macro_external_main_xml_entities_and_fake_extensions_are_rejected(): void
    {
        $files = [
            UploadedFile::fake()->createWithContent('falso.docx', 'no es un Word'),
            $this->word(['word/document.xml' => null]),
            $this->word(['word/vbaProject.bin' => 'macro ficticia']),
            $this->word(['[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.ms-word.document.macroEnabled.main+xml"/></Types>']),
            $this->word(['_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" TargetMode="External" Target="https://example.test/document.xml"/></Relationships>']),
            $this->word(['word/document.xml' => '<!DOCTYPE x [<!ENTITY x SYSTEM "file:///archivo-no-existe-qa">]><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">&x;</w:document>']),
            $this->word(['../archivo.txt' => 'ruta falsa']),
            $this->word([], 'falso.pdf'),
        ];
        foreach ($files as $file) {
            try {
                app(ReceiptUploadValidator::class)->validate($file);
                $this->fail('Debe rechazar '.$file->getClientOriginalName());
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('file', $e->errors());
            }
        }
    }

    public function test_expanded_docx_limit_and_other_modules_retain_original_formats(): void
    {
        $file = $this->word(['word/document.xml' => str_repeat('x', 51 * 1024 * 1024)]);
        try {
            app(ReceiptUploadValidator::class)->validate($file);
            $this->fail('Debe limitar expansión');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('50 MiB', $e->errors()['file'][0]);
        }
        try {
            app(DocumentUploadValidator::class)->validate($this->word());
            $this->fail('Otros módulos no permiten Word');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
    }

    public function test_livewire_error_correction_attachment_and_reload(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [$task] = $this->fixture();
        $component = Livewire::test(ReceiptDirectory::class)->call('show', $task->rec_id)->set('attachment', $this->word(['word/document.xml' => '<falso/>']))->call('attach')->assertHasErrors('attachmentForm.file');
        $component->set('attachment', $this->word());
        app(ReceiptUploadValidator::class)->validate($component->get('attachment'));
        $component->call('attach');
        $this->assertSame([], $component->errors()->toArray());
        $component->assertSee('Recibo QA.docx')->assertSee('Adjunto Recibo');
        Livewire::test(ReceiptDirectory::class)->call('show', $task->rec_id)->assertSee('Recibo QA.docx');
        $this->assertSame('sin_solicitud', $task->fresh()->rec_estado);
        $this->assertNull($task->fresh()->rec_fecha_envio);
    }
}
