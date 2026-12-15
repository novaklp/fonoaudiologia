<?php

namespace Tests\Feature;

use App\Livewire\InvoiceDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\Configuracion;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\ResolucionArancelaria;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\AuthorizationService;
use App\Services\DocumentService;
use App\Services\ExactDecimal;
use App\Services\InvoiceAttachmentService;
use App\Services\InvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create(['usu_nombre' => 'Facturas QA', 'usu_email' => 'facturas@example.test', 'usu_password' => 'FacturasSoloQA123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $clinic = Clinica::create(['cli_nombre' => 'Sede facturas QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $os = ObraSocial::create(['os_nombre' => 'Cobertura facturas QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $patient = Paciente::create(['pac_codigo' => 'FAC-QA-1', 'pac_nombre_completo' => 'Paciente factura QA', 'pac_dni' => '82000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);

        return [$patient, $clinic, $os, $user];
    }

    private function input(Paciente $p, array $override = []): array
    {
        return array_replace(['institutional' => false, 'patient_id' => (string) $p->pac_id, 'clinic_id' => (string) $p->pac_cli_id, 'coverage_id' => (string) $p->pac_os_id, 'point' => '1', 'number' => '23', 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '8', 'unit_value' => '1000,10', 'amount' => '8000.80', 'percentage' => '100', 'description' => 'Prestaciones QA'], $override);
    }

    private function register(Paciente $p, array $override = [], ?string $token = null): Factura
    {
        return app(InvoiceService::class)->register($this->input($p, $override), $token ?? (string) Str::uuid());
    }

    private function nc(array $extra = []): array
    {
        return array_replace(['point' => '1', 'number' => '23', 'issued_on' => '2026-01-21', 'description' => 'Anulación total ficticia'], $extra);
    }

    private function rejected(callable $action, string $field): void
    {
        $count = Factura::count();
        $audits = AuditoriaLog::count();
        try {
            $action();
            $this->fail('Debió rechazar '.$field);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
        $this->assertSame($count, Factura::count());
        $this->assertSame($audits, AuditoriaLog::count());
    }

    public function test_private_invoice_originals_integrity_roles_and_idempotency(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [$p,,,$user] = $this->fixture();
        $row = $this->register($p, ['institutional' => true, 'patient_id' => null, 'sessions' => '0']);
        $service = app(InvoiceAttachmentService::class);
        $file = UploadedFile::fake()->image('Institucional QA.jpg', 10, 10);
        $token = (string) Str::uuid();
        $media = $service->attach($row->fac_id, $file, $token);
        $this->assertSame($media->id, $service->attach($row->fac_id, $file, $token)->id);
        $second = $service->attach($row->fac_id, $file, (string) Str::uuid());
        $this->assertSame(2, $row->media()->count());
        $this->assertNotSame($media->getPath(), $second->getPath());
        $response = $this->get($media->getUrl());
        $response->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get($media->getUrl().'?download=1')->assertDownload('Institucional QA.jpg');
        $other = $this->register($p, ['number' => '24']);
        $this->get(route('invoices.file', [$other->fac_id, $media->id]))->assertNotFound();
        $user->update(['usu_rol' => 'profesional']);
        $this->get($media->getUrl())->assertOk();
        Livewire::test(InvoiceDirectory::class)->call('show', $row->fac_id)->assertDontSee('Conservar original')->call('attach')->assertForbidden();
        Storage::disk('documents')->put($media->getPathRelativeToRoot(), 'alterado');
        $this->get($media->getUrl())->assertStatus(409);
        Storage::disk('documents')->delete($media->getPathRelativeToRoot());
        $this->get($media->getUrl())->assertNotFound();

    }

    public function test_attachment_audit_rollback_preserves_prior_originals(): void
    {
        Storage::fake('documents');
        [$p] = $this->fixture();
        $row = $this->register($p);
        $service = app(InvoiceAttachmentService::class);
        $service->attach($row->fac_id, UploadedFile::fake()->image('primero.png'), (string) Str::uuid());
        $files = Storage::disk('documents')->allFiles();
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('QA rollback'));
        try {
            $service->attach($row->fac_id, UploadedFile::fake()->image('segundo.png'), (string) Str::uuid());
            $this->fail('Debe revertir');
        } catch (\RuntimeException $e) {
            $this->assertSame('QA rollback', $e->getMessage());
        }
        $this->assertSame($files, Storage::disk('documents')->allFiles());
        $this->assertSame(1, $row->media()->count());
    }

    public function test_presentation_audit_failure_rolls_back_event_and_state(): void
    {
        [$p] = $this->fixture();
        $row = $this->register($p);
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('QA rollback presentación'));
        try {
            app(InvoiceService::class)->present($row->fac_id, ['date' => '2026-01-21T10:30', 'channel' => 'email', 'destination' => 'portal@example.test', 'status' => 'aprobada'], InvoiceService::version($row));
            $this->fail('Debe revertir');
        } catch (\RuntimeException $e) {
            $this->assertSame('QA rollback presentación', $e->getMessage());
        }
        $this->assertSame(0, Presentacion::count());
        $this->assertSame('emitida', $row->fresh()->fac_estado);
    }

    public function test_guest_and_professional_permissions_on_all_actions(): void
    {
        $this->get('/facturas')->assertRedirect('/ingresar');
        $this->get('/facturas/1/archivos/1')->assertRedirect('/ingresar');
        [$p,,,$user] = $this->fixture();
        $row = $this->register($p);
        $user->update(['usu_rol' => 'profesional']);
        $this->get('/facturas')->assertOk();
        Livewire::test(InvoiceDirectory::class)->call('show', $row->fac_id)->assertSee('FC 00001-00000023')->assertDontSee('Registrar NC total')->call('create')->assertForbidden();
        Livewire::test(InvoiceDirectory::class)->call('credit', $row->fac_id)->assertForbidden();
        Livewire::test(InvoiceDirectory::class)->call('present', $row->fac_id)->assertForbidden();
        Livewire::test(InvoiceDirectory::class)->call('save')->assertForbidden();
        Livewire::test(InvoiceDirectory::class)->call('savePresentation')->assertForbidden();
    }

    public function test_canonical_identity_exact_decimals_and_historical_context(): void
    {
        [$p,$clinic,$os] = $this->fixture();
        Configuracion::create(['cfg_clave' => 'razon_social', 'cfg_grupo' => 'fiscal', 'cfg_valor' => 'Emisor QA original']);
        $row = $this->register($p);
        $this->assertSame('00001', $row->fac_punto_venta);
        $this->assertSame('00000023', $row->fac_numero);
        $this->assertSame('8000.80', $row->fac_importe_bruto);
        $this->assertSame('1000.10', $row->fac_valor_unitario);
        $original = $row->fac_contexto;
        $p->update(['pac_nombre_completo' => 'Cambió nombre']);
        $clinic->update(['cli_nombre' => 'Cambió sede', 'cli_porcentaje_comision' => '30']);
        $os->update(['os_nombre' => 'Cambió cobertura']);
        Configuracion::where('cfg_clave', 'razon_social')->update(['cfg_valor' => 'Cambió emisor']);
        $this->assertSame($original, $row->fresh()->fac_contexto);
        Livewire::test(InvoiceDirectory::class)->call('show', $row->fac_id)->assertSee('Paciente factura QA')->assertSee('Emisor QA original')->assertSee('Cobertura facturas QA');
        $this->rejected(fn () => $this->register($p, ['point' => '00001', 'number' => '00000023']), 'record');
        $this->assertSame(1, AuditoriaLog::where('aud_entidad', 'facturas')->count());
    }

    public function test_invalid_input_never_rounds_or_accepts_ambiguous_money(): void
    {
        [$p] = $this->fixture();
        $this->rejected(fn () => $this->register($p, ['patient_id' => '']), 'patient_id');
        foreach (['1.234,56', '1,234.56', '1.005', '-2', '1e3', '99999999999.99'] as $value) {
            $this->rejected(fn () => $this->register($p, ['amount' => $value]), 'amount');
        }
        $this->rejected(fn () => $this->register($p, ['percentage' => '100.01']), 'percentage');
        $this->rejected(fn () => $this->register($p, ['amount' => '0']), 'amount');
        $this->rejected(fn () => $this->register($p, ['point' => '0']), 'point');
        $this->rejected(fn () => $this->register($p, ['number' => '123456789']), 'number');
        $this->rejected(fn () => $this->register($p, ['cae' => '123', 'cae_expires' => '']), 'cae_expires');
        $this->assertSame('9.999.999.999,99', ExactDecimal::display('9999999999.99'));
        $this->assertSame('0.01', ExactDecimal::canonical('0,01'));
    }

    public function test_discrepancies_warn_and_preserve_real_amount_without_overflow(): void
    {
        [$p] = $this->fixture();
        $auth = app(AuthorizationService::class)->save($p->pac_id, null, ['number' => 'AUT-FAC', 'coverage_id' => $p->pac_os_id, 'from' => '2026-01-01', 'to' => '2026-12-31', 'service' => 'QA', 'sessions' => 4, 'unit' => 'mes', 'confirm' => true]);
        $res = ResolucionArancelaria::create(['res_codigo' => 'QA', 'res_anio' => 2026, 'res_mes' => 1, 'res_valor_sesion' => '999.99', 'res_vigente_desde' => '2026-01-01']);
        $row = $this->register($p, ['authorization_id' => (string) $auth->aut_id, 'resolution_id' => (string) $res->res_id, 'amount' => '7777.77']);
        $this->assertSame('7777.77', $row->fac_importe_bruto);
        $this->assertStringContainsString('superan', implode(' ', $row->fac_contexto['advertencias']));
        $this->assertStringContainsString('difiere', implode(' ', $row->fac_contexto['advertencias']));
        $big = $this->register($p, ['number' => '24', 'sessions' => '65535', 'unit_value' => '9999999999.99', 'percentage' => '100.00', 'amount' => '9999999999.99']);
        $this->assertSame('9999999999.99', $big->fac_importe_bruto);
    }

    public function test_authorization_and_document_relationships_are_scoped(): void
    {
        Storage::fake('documents');
        [$p,,$os] = $this->fixture();
        $other = $p->replicate();
        $other->fill(['pac_codigo' => 'FAC-QA-2', 'pac_dni' => '82000002'])->save();
        $auth = app(AuthorizationService::class)->save($other->pac_id, null, ['number' => 'AJENA', 'coverage_id' => $os->os_id, 'confirm' => false]);
        $this->rejected(fn () => $this->register($p, ['authorization_id' => (string) $auth->aut_id]), 'authorization_id');
        $doc = app(DocumentService::class)->upload($other->pac_id, ['type' => 'factura', 'period' => '2026-01'], UploadedFile::fake()->image('QA.jpg'), (string) Str::uuid());
        $this->rejected(fn () => $this->register($p, ['document_id' => (string) $doc->doc_id]), 'document_id');
        $doc2 = app(DocumentService::class)->upload($p->pac_id, ['type' => 'factura', 'period' => '2026-02'], UploadedFile::fake()->image('QA.jpg'), (string) Str::uuid());
        $this->rejected(fn () => $this->register($p, ['document_id' => (string) $doc2->doc_id]), 'document_id');
        $valid = app(DocumentService::class)->upload($p->pac_id, ['type' => 'factura', 'period' => '2026-01'], UploadedFile::fake()->image('QA.jpg'), (string) Str::uuid());
        $row = $this->register($p, ['document_id' => (string) $valid->doc_id]);
        $this->assertSame($valid->doc_id, $row->fac_doc_id);
    }

    public function test_institutional_and_tokens_do_not_duplicate_requests(): void
    {
        [$p] = $this->fixture();
        $token = (string) Str::uuid();
        $input = $this->input($p, ['institutional' => true, 'patient_id' => null, 'sessions' => '0', 'unit_value' => '0', 'amount' => '123456.78']);
        $row = app(InvoiceService::class)->register($input, $token);
        $this->assertNull($row->fac_pac_id);
        $this->assertSame($row->fac_id, app(InvoiceService::class)->register($input, $token)->fac_id);
        $this->rejected(fn () => app(InvoiceService::class)->register(array_replace($input, ['description' => 'otro']), $token), 'record');
        $this->rejected(fn () => $this->register($p, ['institutional' => true]), 'patient_id');
    }

    public function test_credit_total_links_cancels_once_and_excludes_both_from_receivables(): void
    {
        [$p] = $this->fixture();
        Configuracion::create(['cfg_clave' => 'domicilio', 'cfg_grupo' => 'fiscal', 'cfg_valor' => 'Domicilio fiscal anterior QA']);
        $row = $this->register($p);
        Configuracion::where('cfg_clave', 'domicilio')->update(['cfg_valor' => 'Domicilio fiscal nuevo QA']);
        $token = (string) Str::uuid();
        $credit = app(InvoiceService::class)->credit($row->fac_id, $this->nc(), $token);
        $this->assertSame('Domicilio fiscal nuevo QA', $credit->fac_contexto['fiscal']['domicilio']);
        $this->assertSame('Domicilio fiscal anterior QA', $row->fresh()->fac_contexto['fiscal']['domicilio']);
        $this->assertSame('NC', $credit->fac_tipo);
        $this->assertSame($row->fac_id, $credit->fac_nc_de_id);
        $this->assertSame('8000.80', $credit->fac_importe_bruto);
        $this->assertSame('anulada_nc', $row->fresh()->fac_estado);
        $this->assertSame(0, Factura::exigibles()->count());
        $this->assertSame($credit->fac_id, app(InvoiceService::class)->credit($row->fac_id, $this->nc(), $token)->fac_id);
        $this->rejected(fn () => app(InvoiceService::class)->credit($row->fac_id, $this->nc(['number' => '24']), (string) Str::uuid()), 'record');
        $this->rejected(fn () => app(InvoiceService::class)->credit($credit->fac_id, $this->nc(['number' => '24']), (string) Str::uuid()), 'record');
        Livewire::test(InvoiceDirectory::class)->call('show', $row->fac_id)->assertSee('NC 00001-00000023')->assertSee('Excluida de la cartera exigible');
    }

    public function test_credit_validation_and_audit_failure_keep_original_unchanged(): void
    {
        [$p] = $this->fixture();
        $row = $this->register($p);
        $this->rejected(fn () => app(InvoiceService::class)->credit($row->fac_id, $this->nc(['issued_on' => '2026-01-19']), (string) Str::uuid()), 'issued_on');
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('QA auditoría fallida'));
        try {
            app(InvoiceService::class)->credit($row->fac_id, $this->nc(), (string) Str::uuid());
            $this->fail('Rollback requerido');
        } catch (\RuntimeException $e) {
            $this->assertSame('QA auditoría fallida', $e->getMessage());
        }
        $this->assertSame(1, Factura::count());
        $this->assertSame('emitida', $row->fresh()->fac_estado);
    }

    public function test_presentations_are_append_only_and_stale_updates_rejected(): void
    {
        [$p] = $this->fixture();
        $row = $this->register($p);
        $version = InvoiceService::version($row);
        $data = ['date' => '2026-01-21T10:30', 'channel' => 'portal', 'destination' => 'Portal QA', 'status' => 'en_auditoria', 'notes' => 'Primera presentación'];
        $event = app(InvoiceService::class)->present($row->fac_id, $data, $version);
        $this->assertSame('13:30', $event->pre_fecha->format('H:i'));
        $this->assertSame('presentada', $row->fresh()->fac_estado);
        $this->rejected(fn () => app(InvoiceService::class)->present($row->fac_id, $data, $version), 'record');
        $row->refresh();
        $version = InvoiceService::version($row);
        $this->rejected(fn () => app(InvoiceService::class)->present($row->fac_id, array_replace($data, ['status' => 'observada', 'notes' => '']), $version), 'notes');
        app(InvoiceService::class)->present($row->fac_id, array_replace($data, ['date' => '2026-01-22T11:00', 'status' => 'observada', 'notes' => 'Falta planilla']), $version);
        $this->assertSame(2, Presentacion::count());
        $this->assertSame('observada', $row->fresh()->fac_estado);
        Livewire::test(InvoiceDirectory::class)->call('show', $row->fac_id)->assertSee('Falta planilla')->assertSee('Primera presentación');
        app(InvoiceService::class)->credit($row->fac_id, $this->nc(['issued_on' => '2026-01-23']), (string) Str::uuid());
        $this->rejected(fn () => app(InvoiceService::class)->present($row->fac_id, $data, InvoiceService::version($row->fresh())), 'record');
    }

    public function test_sending_and_receiving_by_either_channel_do_not_imply_approval_or_payment(): void
    {
        [$patient] = $this->fixture();
        foreach (['email', 'portal'] as $index => $channel) {
            $invoice = $this->register($patient, ['number' => (string) (800 + $index)]);
            foreach (['enviada', 'recibida', 'en_auditoria', 'aprobada'] as $step => $status) {
                $event = app(InvoiceService::class)->present($invoice->fac_id, ['date' => '2026-01-'.(21 + $step).'T10:30', 'channel' => $channel, 'destination' => 'Destino QA', 'status' => $status, 'notes' => 'Control manual QA'], InvoiceService::version($invoice->fresh()));
                $this->assertSame($status, $event->pre_estado_portal);
                $this->assertSame($channel, $event->pre_canal);
                $this->assertSame($status === 'aprobada' ? 'aprobada' : 'presentada', $invoice->fresh()->fac_estado);
                $this->assertSame(0, $invoice->imputaciones()->count());
            }
            $this->assertSame(4, $invoice->presentaciones()->count());
            Livewire::test(InvoiceDirectory::class)->call('show', $invoice->fac_id)->assertSee('Enviada')->assertSee('Recibida')->assertSee('Control manual QA');
        }
    }

    public function test_follow_up_prefills_last_observed_situation_and_keeps_repeated_controls(): void
    {
        [$patient] = $this->fixture();
        $invoice = $this->register($patient);
        $component = Livewire::test(InvoiceDirectory::class)->call('present', $invoice->fac_id)
            ->assertSet('presentation.channel', '')->assertSet('presentation.status', 'enviada')
            ->set('presentation.date', '2026-01-21T10:30')->set('presentation.destination', 'facturas@example.test')
            ->call('savePresentation')->assertHasErrors('presentation.channel')
            ->set('presentation.channel', 'email')->assertSee('Por email: autorización, factura y planilla de asistencia.')
            ->call('savePresentation')->assertHasNoErrors();
        $invoice->refresh();
        $oldVersion = InvoiceService::version($invoice);
        $component->call('present', $invoice->fac_id)->assertSet('presentation.channel', 'email')
            ->assertSet('presentation.destination', 'facturas@example.test')->assertSet('presentation.status', 'enviada')
            ->assertSet('presentation.date', '')->set('presentation.date', '2026-01-22T11:00')
            ->set('presentation.notes', 'Revisado, todavía sin respuesta')->call('savePresentation')->assertHasNoErrors();
        $this->assertSame(2, $invoice->presentaciones()->count());
        $this->assertSame('presentada', $invoice->fresh()->fac_estado);
        $this->rejected(fn () => app(InvoiceService::class)->present($invoice->fac_id, ['date' => '2026-01-23T10:00', 'channel' => 'portal', 'destination' => 'Portal QA', 'status' => 'recibida'], $oldVersion), 'record');
        $component->call('present', $invoice->fac_id)->set('presentation.channel', 'portal')
            ->assertSee('Por portal: factura y planilla de asistencia; no se incluye la autorización.');
    }

    public function test_sending_event_and_invoice_state_rollback_together(): void
    {
        [$patient] = $this->fixture();
        $invoice = $this->register($patient);
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo QA envío'));
        try {
            app(InvoiceService::class)->present($invoice->fac_id, ['date' => '2026-01-21T10:30', 'channel' => 'email', 'destination' => 'facturas@example.test', 'status' => 'enviada'], InvoiceService::version($invoice));
            $this->fail('Debe revertir envío');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo QA envío', $error->getMessage());
        }
        $this->assertSame(0, $invoice->presentaciones()->count());
        $this->assertSame('emitida', $invoice->fresh()->fac_estado);
    }

    public function test_livewire_validation_then_success_search_and_reload(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [$p] = $this->fixture();
        app(AuthorizationService::class)->save($p->pac_id, null, [
            'number' => 'AUT-LIVEWIRE-1',
            'coverage_id' => $p->pac_os_id,
            'from' => '2026-01-01',
            'to' => '2026-12-31',
            'service' => 'Fonoaudiología',
            'confirm' => true,
        ]);
        $attendancePdf = UploadedFile::fake()->createWithContent('asistencia.pdf', Pdf::loadHTML('<p>Asistencia QA</p>')->output());
        $component = Livewire::test(InvoiceDirectory::class)->call('create')->call('save')->assertHasErrors('form.amount');
        $component->set('form', $this->input($p))->set('attendanceUpload', $attendancePdf)->call('save')->assertHasNoErrors()->assertSee('FC 00001-00000023');
        $this->assertSame(1, Factura::count());
        Livewire::test(InvoiceDirectory::class)->set('search', 'Paciente factura QA')->assertSee('00000023')->set('period', '2026-02')->assertDontSee('00000023')->call('clearFilters')->assertSee('00000023');
    }
}
