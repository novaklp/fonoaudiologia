<?php

namespace Tests\Feature;

use App\Livewire\Catalog;
use App\Livewire\InvoiceDirectory;
use App\Livewire\PatientAuthorizations;
use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\DocumentoPeriodo;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AuthorizationService;
use App\Services\DocumentExtractionService;
use App\Services\InvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Composer\CaBundle\CaBundle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $admin = Usuario::create([
            'usu_nombre' => 'Verificación QA',
            'usu_email' => 'verificacion@example.test',
            'usu_password' => 'SoloQA123456!',
            'usu_rol' => 'admin',
            'usu_activo' => true,
        ]);
        $this->actingAs($admin);

        $clinic = Clinica::create(['cli_nombre' => 'Clínica QA Lectura', 'cli_porcentaje_comision' => '25.00', 'cli_es_propio' => false]);
        $coverage = ObraSocial::create(['os_nombre' => 'Cobertura QA Lectura', 'os_cuit' => '30693494385', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100.00']);
        $otherCoverage = ObraSocial::create(['os_nombre' => 'Otra Cobertura QA', 'os_cuit' => '30546662671', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '80.00']);
        $patient = Paciente::create([
            'pac_codigo' => 'DOC-001',
            'pac_nombre_completo' => 'Paciente Prueba Lectura',
            'pac_dni' => '45112233',
            'pac_numero_afiliado' => 'AF-9988',
            'pac_cli_id' => $clinic->cli_id,
            'pac_os_id' => $coverage->os_id,
            'pac_estado' => 'activo',
        ]);

        $auth = app(AuthorizationService::class)->save($patient->pac_id, null, [
            'number' => 'AUT-2026-01',
            'coverage_id' => $coverage->os_id,
            'from' => '2026-11-01',
            'to' => '2026-12-31',
            'service' => 'Fonoaudiología ambulatoria',
            'sessions' => '8',
            'unit' => 'mes',
            'affiliate' => 'AF-9988',
            'confirm' => true,
        ]);

        return [$admin, $clinic, $coverage, $otherCoverage, $patient, $auth];
    }

    private function pdfUpload(string $filename, string $html): UploadedFile
    {
        $bytes = Pdf::loadHTML('<html><body>'.$html.'</body></html>')->output();

        return UploadedFile::fake()->createWithContent($filename, $bytes);
    }

    public function test_local_pdf_extraction_matches_patient_coverage_clinic_and_reports_warnings_without_writes(): void
    {
        [$admin, $clinic, $coverage, $otherCoverage, $patient, $auth] = $this->fixture();

        $invoicePdf = $this->pdfUpload('factura_arca.pdf', '
            <p>FACTURA C</p>
            <p>Punto de Venta: 00002 Comp. Nro: 00000145</p>
            <p>Fecha de Emisión: 18/11/2026</p>
            <p>Período Facturado Desde: 01/11/2026</p>
            <p>CUIT: 30-69349438-5</p>
            <p>Razón Social: Cobertura QA Lectura</p>
            <p>Paciente: Paciente Prueba Lectura DNI: 45.112.233</p>
            <p>Descripción: Sesiones de fonoaudiología noviembre 2026</p>
            <p>Cantidad: 8</p>
            <p>Precio Unit.: $ 15.000,00</p>
            <p>Importe Total: $ 120.000,00</p>
            <p>CAE N°: 74481234567890</p>
            <p>Fecha de Vto. de CAE: 28/11/2026</p>
        ');

        $result = app(DocumentExtractionService::class)->extractInvoice($invoicePdf);

        $this->assertSame('pdf_local', $result['source']);
        $this->assertTrue($result['ready']);
        $this->assertSame([], $result['missing']);
        $this->assertSame((string) $patient->pac_id, $result['fields']['patient_id']);
        $this->assertSame((string) $clinic->cli_id, $result['fields']['clinic_id']);
        $this->assertSame((string) $coverage->os_id, $result['fields']['coverage_id']);
        $this->assertSame((string) $auth->aut_id, $result['fields']['authorization_id']);
        $this->assertSame('2', $result['fields']['point']);
        $this->assertSame('145', $result['fields']['number']);
        $this->assertSame('2026-11-18', $result['fields']['issued_on']);
        $this->assertSame('2026-11', $result['fields']['period']);
        $this->assertSame('8', $result['fields']['sessions']);
        $this->assertSame('15000.00', $result['fields']['unit_value']);
        $this->assertSame('120000.00', $result['fields']['amount']);
        $this->assertSame('74481234567890', $result['fields']['cae']);
        $this->assertSame('2026-11-28', $result['fields']['cae_expires']);
        $this->assertContains('patient_id', $result['extracted_keys']);
        $this->assertContains('coverage_id', $result['extracted_keys']);
        $this->assertContains('amount', $result['extracted_keys']);
        $this->assertContains('clinic_id', $result['profile_keys']);
        $this->assertContains('authorization_id', $result['profile_keys']);
        $this->assertContains('percentage', $result['profile_keys']);
        $this->assertNotContains('Sede (desde ficha)', array_column($result['detected'], 'label'));
        $this->assertContains('Sede de ficha', array_column($result['profile_summary'], 'label'));
        $this->assertSame(0, Factura::count());
        $this->assertSame(0, DocumentoPeriodo::count());

        // Partial PDF with mismatched coverage CUIT reports missing fields and mismatch warning.
        $mismatchPdf = $this->pdfUpload('factura_parcial.pdf', '
            <p>CUIT: 30-54666267-1</p>
            <p>DNI: 45112233</p>
            <p>Fecha de Emisión: 18/11/2026</p>
        ');
        $partial = app(DocumentExtractionService::class)->extractInvoice($mismatchPdf);
        $this->assertFalse($partial['ready']);
        $this->assertSame((string) $otherCoverage->os_id, $partial['fields']['coverage_id']);
        $this->assertContains('amount', array_column($partial['missing'], 'key'));
        $this->assertNotEmpty(array_filter($partial['warnings'], fn ($w) => str_contains($w, 'difiere de la ficha del paciente')));
    }

    public function test_image_verification_degrades_cleanly_without_key(): void
    {
        $this->fixture();
        $png = UploadedFile::fake()->image('factura_foto.png', 20, 20);

        config(['services.gemini.api_key' => null]);
        Http::fake();
        $noKey = app(DocumentExtractionService::class)->extractInvoice($png);
        Http::assertNothingSent();
        $this->assertSame('manual', $noKey['source']);
        $this->assertFalse($noKey['ready']);
        $this->assertNotEmpty(array_filter($noKey['warnings'], fn ($w) => str_contains($w, 'GEMINI_API_KEY')));
    }

    public function test_image_verification_uses_gemini_when_configured(): void
    {
        [, $clinic, $coverage, , $patient] = $this->fixture();
        $png = UploadedFile::fake()->image('factura_foto.png', 20, 20);

        config(['services.gemini.api_key' => 'qa-dummy-gemini-key', 'services.gemini.model' => 'gemini-2.5-flash']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'point' => '00001',
                                    'number' => '00000321',
                                    'cae' => '75112233445566',
                                    'cae_expires' => '2026-11-30',
                                    'issued_on' => '2026-11-20',
                                    'period' => '2026-11',
                                    'sessions' => 6,
                                    'unit_value' => '12.500,00',
                                    'amount' => '75.000,00',
                                    'description' => 'Fonoaudiología nov 2026',
                                    'patient_dni' => '45.112.233',
                                    'coverage_cuit' => '30-69349438-5',
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'number' => 'AUT-IMG-88',
                                    'from' => '2026-11-01',
                                    'to' => '2026-12-31',
                                    'service' => 'Terapia del lenguaje',
                                    'sessions' => 8,
                                    'unit' => 'mes',
                                    'patient_dni' => '99887766',
                                    'coverage_cuit' => '30-69349438-5',
                                ]),
                            ]],
                        ],
                    ]],
                ], 200),
        ]);

        $withGemini = app(DocumentExtractionService::class)->extractInvoice($png);
        $this->assertSame('gemini', $withGemini['source']);
        $this->assertTrue($withGemini['ready']);
        $this->assertSame((string) $patient->pac_id, $withGemini['fields']['patient_id']);
        $this->assertSame((string) $clinic->cli_id, $withGemini['fields']['clinic_id']);
        $this->assertSame((string) $coverage->os_id, $withGemini['fields']['coverage_id']);
        $this->assertSame('75000.00', $withGemini['fields']['amount']);
        $this->assertSame('12500.00', $withGemini['fields']['unit_value']);

        // Authorization image with mismatched DNI flags an explicit warning against the patient.
        $authPng = UploadedFile::fake()->image('autorizacion.png', 20, 20);
        $authResult = app(DocumentExtractionService::class)->extractAuthorization($patient->pac_id, $authPng);
        $this->assertSame('gemini', $authResult['source']);
        $this->assertFalse($authResult['matched']['dni_matches']);
        $this->assertNotEmpty(array_filter($authResult['warnings'], fn ($w) => str_contains($w, '99887766') && str_contains($w, 'no coincide')));
    }

    public function test_livewire_guided_invoice_and_authorization_save_both_records_and_attachments(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [, , , , $patient] = $this->fixture();

        $invoicePdf = $this->pdfUpload('fc_0001_00000210.pdf', '
            <p>Punto de Venta: 00001 Comp. Nro: 00000210</p>
            <p>Fecha de Emisión: 19/11/2026</p>
            <p>Período: 2026-11</p>
            <p>CUIT: 30-69349438-5</p>
            <p>DNI: 45112233</p>
            <p>Descripción: Sesiones fonoaudiológicas mes 11</p>
            <p>Precio Unit.: 10000,00</p>
            <p>Importe Total: 80000,00</p>
        ');
        $attendancePdf = $this->pdfUpload('planilla_noviembre.pdf', '
            <p>Planilla de asistencia mensual</p>
            <p>DNI: 45112233</p>
            <p>Período: 2026-11</p>
            <p>Sesiones asistidas: 8</p>
        ');

        $invoiceComponent = Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->set('invoiceUpload', $invoicePdf)
            ->set('attendanceUpload', $attendancePdf)
            ->call('verifyUpload')
            ->assertSee('Verificación completa')
            ->assertSet('form.number', '210')
            ->assertSet('form.sessions', '8')
            ->assertSet('form.amount', '80000.00');

        $invoiceComponent->call('save')->assertHasNoErrors()->assertSee('adjuntos');

        $invoice = Factura::where('fac_numero', '00000210')->firstOrFail();
        $this->assertSame(1, $invoice->getMedia('original')->count());
        $attendanceDoc = DocumentoPeriodo::where('doc_pac_id', $patient->pac_id)->where('doc_tipo', 'asistencia')->where('doc_periodo', '2026-11')->first();
        $this->assertNotNull($attendanceDoc);
        $this->assertSame('planilla_noviembre.pdf', $attendanceDoc->doc_nombre_original);

        // Authorization guided upload + save attaches original in Documentos del paciente.
        $authPdf = $this->pdfUpload('autorizacion_2027.pdf', '
            <h2>Autorización de Prestación</h2>
            <p>Autorización N°: AUT-2027-99</p>
            <p>DNI: 45112233</p>
            <p>CUIT: 30-69349438-5</p>
            <p>Vigencia desde: 01/01/2027</p>
            <p>Vigencia hasta: 30/06/2027</p>
            <p>Prestación: Rehabilitación fonoaudiológica</p>
            <p>12 sesiones por mes</p>
        ');

        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])
            ->call('create')
            ->set('authUpload', $authPdf)
            ->call('verifyUpload')
            ->assertSet('form.number', 'AUT-2027-99')
            ->assertSet('form.service', 'Rehabilitación fonoaudiológica')
            ->assertSet('form.from', '2027-01-01')
            ->assertSet('form.to', '2027-06-30')
            ->assertSet('form.sessions', '12')
            ->assertSet('form.unit', 'mes')
            ->set('form.confirm', true)
            ->call('save')
            ->assertHasNoErrors();

        $savedAuth = Autorizacion::where('aut_numero', 'AUT-2027-99')->firstOrFail();
        $this->assertSame('validada', $savedAuth->aut_estado);
        $authDoc = DocumentoPeriodo::where('doc_aut_id', $savedAuth->aut_id)->where('doc_tipo', 'autorizacion')->first();
        $this->assertNotNull($authDoc);
        $this->assertSame('autorizacion_2027.pdf', $authDoc->doc_nombre_original);
    }

    public function test_invalid_file_does_not_create_invoice_and_professional_is_forbidden(): void
    {
        [$admin, , , , $patient] = $this->fixture();
        $badFile = UploadedFile::fake()->create('script.txt', 5, 'text/plain');

        try {
            app(DocumentExtractionService::class)->extractInvoice($badFile);
            $this->fail('Debió rechazar archivo no permitido');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }

        Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->set('invoiceUpload', $badFile)
            ->call('verifyUpload')
            ->assertHasErrors('verificationForm.file');

        $admin->update(['usu_rol' => 'profesional']);
        $this->actingAs($admin->fresh());

        Livewire::test(InvoiceDirectory::class)->call('verifyUpload')->assertForbidden();
        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])->call('verifyUpload')->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(DocumentExtractionService::class)->extractInvoice($this->pdfUpload('ok.pdf', '<p>Test</p>'));
    }

    public function test_ca_bundle_and_gemini_error_diagnostics_and_visual_field_states(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [, , , , $patient] = $this->fixture();

        $caBundle = CaBundle::getSystemCaRootBundlePath();
        $this->assertTrue(is_string($caBundle) && $caBundle !== '' && file_exists($caBundle));

        config(['services.gemini.api_key' => 'qa-secret-never-leak', 'services.gemini.model' => 'gemini-2.5-flash']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'API key not valid']], 401)
                ->push(['error' => ['message' => 'Resource exhausted']], 429),
        ]);

        $png = UploadedFile::fake()->image('escaneo_auth.png', 20, 20);
        $unauthorized = app(DocumentExtractionService::class)->extractAuthorization($patient->pac_id, $png);
        $this->assertNotEmpty(array_filter($unauthorized['warnings'], fn ($w) => str_contains($w, 'HTTP 401') && str_contains($w, 'GEMINI_API_KEY')));
        $this->assertStringNotContainsString('qa-secret-never-leak', implode(' ', $unauthorized['warnings']));

        $rateLimited = app(DocumentExtractionService::class)->extractAuthorization($patient->pac_id, $png);
        $this->assertNotEmpty(array_filter($rateLimited['warnings'], fn ($w) => str_contains($w, 'HTTP 429') && str_contains($w, 'cuota')));

        // Partial authorization PDF marks missing doc fields vs prefilled patient ficha fields and clears missing state when completed.
        config(['services.gemini.api_key' => null]);
        $partialAuthPdf = $this->pdfUpload('autorizacion_incompleta.pdf', '
            <p>Autorización N°: AUT-PARCIAL-1</p>
            <p>DNI: 45112233</p>
        ');

        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])
            ->call('create')
            ->set('authUpload', $partialAuthPdf)
            ->call('verifyUpload')
            ->assertSee('2. Datos propios de la autorización')
            ->assertSee('3. Datos del paciente')
            ->assertSee('✓ Leído del archivo')
            ->assertSee('Falta completar')
            ->assertSee('De la ficha')
            ->assertSee('Faltan datos obligatorios de la autorización por completar')
            ->set('form.from', '2026-11-01')
            ->set('form.to', '2026-12-31')
            ->set('form.service', 'Fonoaudiología infantil')
            ->assertSee('Datos obligatorios completos')
            ->assertDontSee('Falta completar manualmente abajo')
            ->set('form.confirm', true)
            ->call('save')
            ->assertHasNoErrors();

        $partialInvoicePdf = $this->pdfUpload('factura_incompleta.pdf', '
            <p>Fecha de Emisión: 20/11/2026</p>
            <p>DNI: 45112233</p>
        ');

        Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->set('invoiceUpload', $partialInvoicePdf)
            ->call('verifyUpload')
            ->assertSee('Faltan datos por completar manualmente')
            ->assertSee('✓ Leído del archivo')
            ->assertSee('Falta completar')
            ->assertSee('De la ficha');
    }

    public function test_save_blocks_mismatched_patient_dni_on_authorization_and_invoice(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [, $clinic, $coverage, , $patient] = $this->fixture();
        $otherPatient = Paciente::create([
            'pac_codigo' => 'DOC-002',
            'pac_nombre_completo' => 'Otro Paciente QA',
            'pac_dni' => '99887766',
            'pac_numero_afiliado' => 'AF-2222',
            'pac_cli_id' => $clinic->cli_id,
            'pac_os_id' => $coverage->os_id,
            'pac_estado' => 'activo',
        ]);

        // Authorization with another patient's DNI cannot be saved onto $patient.
        $wrongAuthPdf = $this->pdfUpload('auth_otro_paciente.pdf', '
            <p>Autorización N°: AUT-OTRO-1</p>
            <p>DNI: 99887766</p>
            <p>Vigencia desde: 01/11/2026</p>
            <p>Vigencia hasta: 31/12/2026</p>
            <p>Prestación: Fonoaudiología</p>
        ');

        Livewire::test(PatientAuthorizations::class, ['patientId' => $patient->pac_id])
            ->call('create')
            ->set('authUpload', $wrongAuthPdf)
            ->call('verifyUpload')
            ->assertSee('Conflicto de paciente')
            ->assertSee('99887766')
            ->set('form.confirm', true)
            ->call('save')
            ->assertHasErrors('form.record');

        $this->assertNull(Autorizacion::where('aut_numero', 'AUT-OTRO-1')->first());

        // Invoice verified for $patient cannot be saved if user switches selection to $otherPatient.
        $invoicePdf = $this->pdfUpload('fc_paciente_uno.pdf', '
            <p>Punto de Venta: 00001 Comp. Nro: 00000555</p>
            <p>Fecha de Emisión: 18/11/2026</p>
            <p>Período: 2026-11</p>
            <p>CUIT: 30-69349438-5</p>
            <p>DNI: 45112233</p>
            <p>Descripción: Sesiones fono</p>
            <p>Cantidad: 4</p>
            <p>Precio Unit.: 10000,00</p>
            <p>Importe Total: 40000,00</p>
        ');

        Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->set('invoiceUpload', $invoicePdf)
            ->call('verifyUpload')
            ->assertSee('Paciente validado:')
            ->set('form.patient_id', (string) $otherPatient->pac_id)
            ->assertSee('Conflicto de paciente')
            ->call('save')
            ->assertHasErrors('form.patient_id');

        $this->assertNull(Factura::where('fac_numero', '00000555')->first());
    }

    public function test_invoice_three_step_wizard_with_report_and_inherited_coverage_methodology(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [, , $coverage, , $patient] = $this->fixture();
        $coverage->update([
            'os_presentacion_canal' => 'email',
            'os_email_facturacion' => 'facturacion@cobertura.test',
            'os_portal_url' => 'https://portal.cobertura.test',
            'os_reglas_facturacion' => 'Enviar PDF antes del día 10 de cada mes.',
        ]);

        $invoicePdf = $this->pdfUpload('fc_wizard.pdf', '
            <p>Punto de Venta: 00002 Comp. Nro: 00000777</p>
            <p>Fecha de Emisión: 18/11/2026</p>
            <p>Período: 2026-11</p>
            <p>CUIT: 30-69349438-5</p>
            <p>DNI: 45112233</p>
            <p>Descripción: Sesiones fonoaudiología noviembre</p>
            <p>Cantidad: 8</p>
            <p>Precio Unit.: 12000,00</p>
            <p>Importe Total: 96000,00</p>
        ');
        $attendancePdf = $this->pdfUpload('asistencia_wizard.pdf', '<p>Planilla asistencia DNI 45112233 8 sesiones</p>');
        $reportPdf = $this->pdfUpload('informe_semestral.pdf', '<p>Informe de tratamiento semestral</p>');

        Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->assertSet('wizardStep', 1)
            ->set('invoiceUpload', $invoicePdf)
            ->call('verifyUpload')
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 2)
            ->set('attendanceUpload', $attendancePdf)
            ->set('requiresReport', true)
            ->set('reportUpload', $reportPdf)
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 3)
            ->assertSee('facturacion@cobertura.test')
            ->assertSee('Enviar PDF antes del día 10 de cada mes.')
            ->assertSet('initialPresentation.channel', 'email')
            ->assertSet('initialPresentation.destination', 'facturacion@cobertura.test')
            ->set('registerPresentationNow', true)
            ->call('save')
            ->assertHasNoErrors();

        $saved = Factura::where('fac_numero', '00000777')->firstOrFail();
        $this->assertSame('presentada', $saved->fac_estado);
        $firstPres = $saved->presentaciones()->firstOrFail();
        $this->assertSame('email', $firstPres->pre_canal);
        $this->assertSame('facturacion@cobertura.test', $firstPres->pre_destino);
        $this->assertNotNull(DocumentoPeriodo::where('doc_pac_id', $patient->pac_id)->where('doc_tipo', 'asistencia')->where('doc_periodo', '2026-11')->first());
        $this->assertNotNull(DocumentoPeriodo::where('doc_pac_id', $patient->pac_id)->where('doc_tipo', 'informe')->where('doc_periodo', '2026-11')->first());

        // Updating coverage methodology in Obras Sociales updates future present() defaults without altering history.
        $coverage->update(['os_presentacion_canal' => 'portal']);
        $second = app(InvoiceService::class)->register([
            'institutional' => false,
            'patient_id' => (string) $patient->pac_id,
            'clinic_id' => (string) $patient->pac_cli_id,
            'coverage_id' => (string) $coverage->os_id,
            'point' => '2',
            'number' => '778',
            'issued_on' => '2026-12-14',
            'period' => '2026-12',
            'sessions' => '4',
            'unit_value' => '12000.00',
            'amount' => '48000.00',
            'percentage' => '100.00',
            'description' => 'Sesiones diciembre',
        ], (string) Str::uuid());

        Livewire::test(InvoiceDirectory::class)
            ->call('present', $second->fac_id)
            ->assertSet('presentation.channel', 'portal')
            ->assertSet('presentation.destination', 'https://portal.cobertura.test');

        $this->assertSame('email', $firstPres->fresh()->pre_canal);
    }

    public function test_wizard_blocks_unvalidated_steps_missing_attendance_or_report_and_unregistered_or_inactive_patients(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [, $clinic, $coverage, , $patient] = $this->fixture();

        // 1. Cannot jump to Step 2 or Step 3 with empty data; maxValidatedStep remains 0.
        Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->call('setWizardStep', 3)
            ->assertSet('wizardStep', 1)
            ->assertSet('maxValidatedStep', 0)
            ->assertHasErrors('form.amount');

        // 2. Invoice PDF with DNI not registered in system -> patient_status = not_found, blocks advance & save.
        $unregisteredPdf = $this->pdfUpload('fc_no_registrado.pdf', '
            <p>Punto de Venta: 00002 Comp. Nro: 00000801</p>
            <p>Fecha de Emisión: 18/11/2026</p>
            <p>Período: 2026-11</p>
            <p>CUIT: 30-69349438-5</p>
            <p>Paciente: Persona Inexistente DNI: 77665544</p>
            <p>Descripción: Sesiones</p>
            <p>Cantidad: 4</p>
            <p>Precio Unit.: 10000,00</p>
            <p>Importe Total: 40000,00</p>
        ');
        $extractedNotFound = app(DocumentExtractionService::class)->extractInvoice($unregisteredPdf);
        $this->assertSame('not_found', $extractedNotFound['matched']['patient_status']);
        $this->assertFalse($extractedNotFound['ready']);

        Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->set('invoiceUpload', $unregisteredPdf)
            ->call('verifyUpload')
            ->assertSee('Paciente no registrado en el sistema')
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 1)
            ->assertHasErrors('form.patient_id');

        // 3. Invoice PDF matching an inactive patient -> patient_status = inactive, blocks advance & save & service.
        $inactivePatient = Paciente::create([
            'pac_codigo' => 'DOC-INACT',
            'pac_nombre_completo' => 'Paciente Inactivo QA',
            'pac_dni' => '33221100',
            'pac_cli_id' => $clinic->cli_id,
            'pac_os_id' => $coverage->os_id,
            'pac_estado' => 'baja',
        ]);
        $inactivePdf = $this->pdfUpload('fc_inactivo.pdf', '
            <p>Punto de Venta: 00002 Comp. Nro: 00000802</p>
            <p>Fecha de Emisión: 18/11/2026</p>
            <p>Período: 2026-11</p>
            <p>CUIT: 30-69349438-5</p>
            <p>DNI: 33221100</p>
            <p>Descripción: Sesiones</p>
            <p>Cantidad: 4</p>
            <p>Precio Unit.: 10000,00</p>
            <p>Importe Total: 40000,00</p>
        ');
        $extractedInactive = app(DocumentExtractionService::class)->extractInvoice($inactivePdf);
        $this->assertSame('inactive', $extractedInactive['matched']['patient_status']);
        $this->assertSame('', $extractedInactive['fields']['patient_id']);
        $this->assertFalse($extractedInactive['ready']);

        Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->set('invoiceUpload', $inactivePdf)
            ->call('verifyUpload')
            ->assertSee('Paciente inactivo en el sistema')
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 1)
            ->assertHasErrors('form.patient_id');

        try {
            app(InvoiceService::class)->register([
                'institutional' => false,
                'patient_id' => (string) $inactivePatient->pac_id,
                'clinic_id' => (string) $clinic->cli_id,
                'coverage_id' => (string) $coverage->os_id,
                'point' => '2',
                'number' => '802',
                'issued_on' => '2026-11-18',
                'period' => '2026-11',
                'sessions' => '4',
                'unit_value' => '10000.00',
                'amount' => '40000.00',
                'percentage' => '100.00',
                'description' => 'Sesiones',
            ], (string) Str::uuid());
            $this->fail('Debió bloquear alta para paciente inactivo');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('patient_id', $e->errors());
        }

        // 4. Ambulatory Step 2 requires attendance sheet and report file when requiresReport is checked.
        $validPdf = $this->pdfUpload('fc_valida_etapas.pdf', '
            <p>Punto de Venta: 00002 Comp. Nro: 00000803</p>
            <p>Fecha de Emisión: 18/11/2026</p>
            <p>Período: 2026-11</p>
            <p>CUIT: 30-69349438-5</p>
            <p>DNI: 45112233</p>
            <p>Descripción: Sesiones</p>
            <p>Cantidad: 4</p>
            <p>Precio Unit.: 10000,00</p>
            <p>Importe Total: 40000,00</p>
        ');
        $attPdf = $this->pdfUpload('att_valida.pdf', '<p>Planilla DNI 45112233</p>');

        $wizard = Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->set('invoiceUpload', $validPdf)
            ->call('verifyUpload')
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 2)
            ->assertSet('maxValidatedStep', 1)
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 2)
            ->assertHasErrors('attendanceUpload')
            ->set('attendanceUpload', $attPdf)
            ->set('requiresReport', true)
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 2)
            ->assertHasErrors('reportUpload');

        // Unchecking requiresReport lets Step 2 pass with attendance sheet.
        $wizard->set('requiresReport', false)
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 3)
            ->assertSet('maxValidatedStep', 2);
    }

    public function test_coverage_catalog_validates_cuit_percentage_whatsapp_and_requirements_in_invoices(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [$admin, $clinic, $coverage] = $this->fixture();

        // 1. Obras Sociales CRUD: CUIT con guiones normalizado, rechazo de duplicado, nomenclador > 0, canal whatsapp sin destino obligatorio y requisitos.
        Livewire::test(Catalog::class, ['kind' => 'obras-sociales'])
            ->call('create')
            ->set('form.nombre', 'Obra Social WhatsApp QA')
            ->set('form.cuit', '30-69349438-5')
            ->set('form.porcentaje_facturacion', '100.00')
            ->call('save')
            ->assertHasErrors('form.cuit');

        Livewire::test(Catalog::class, ['kind' => 'obras-sociales'])
            ->call('create')
            ->set('form.nombre', 'Obra Social WhatsApp QA')
            ->set('form.cuit', '30-71122334-9')
            ->set('form.presentacion_canal', 'whatsapp')
            ->set('form.req_planilla', false)
            ->set('form.req_autorizacion', true)
            ->set('form.req_informe', true)
            ->set('form.req_informe_meses', '6')
            ->set('form.porcentaje_facturacion', '0')
            ->call('save')
            ->assertHasErrors('form.porcentaje_facturacion');

        Livewire::test(Catalog::class, ['kind' => 'obras-sociales'])
            ->call('create')
            ->set('form.nombre', 'Obra Social WhatsApp QA')
            ->set('form.cuit', '30-71122334-9')
            ->set('form.presentacion_canal', 'whatsapp')
            ->set('form.presentacion_destino_otro', '+54 9 11 5555-0000')
            ->set('form.req_planilla', false)
            ->set('form.req_autorizacion', true)
            ->set('form.req_informe', true)
            ->set('form.req_informe_meses', '6')
            ->set('form.porcentaje_facturacion', '100.00')
            ->call('save')
            ->assertHasNoErrors();

        $waCoverage = ObraSocial::where('os_nombre', 'Obra Social WhatsApp QA')->firstOrFail();
        $this->assertSame('30711223349', $waCoverage->os_cuit);
        $this->assertSame('whatsapp', $waCoverage->os_presentacion_canal);
        $this->assertFalse($waCoverage->os_req_planilla);
        $this->assertTrue($waCoverage->os_req_autorizacion);
        $this->assertTrue($waCoverage->os_req_informe);
        $this->assertSame(6, $waCoverage->os_req_informe_meses);

        // 2. Patient without authorization is blocked on Step 1 until quick-auth creates one inline.
        $noAuthPatient = Paciente::create([
            'pac_codigo' => 'DOC-NOAUTH',
            'pac_nombre_completo' => 'Paciente Sin Autorización',
            'pac_dni' => '46778899',
            'pac_numero_afiliado' => 'AF-3030',
            'pac_cli_id' => $clinic->cli_id,
            'pac_os_id' => $waCoverage->os_id,
            'pac_estado' => 'activo',
        ]);

        $invoicePdf = $this->pdfUpload('fc_wa_noauth.pdf', '
            <p>Punto de Venta: 00003 Comp. Nro: 00000950</p>
            <p>Fecha de Emisión: 18/11/2026</p>
            <p>Período: 2026-11</p>
            <p>CUIT: 30-71122334-9</p>
            <p>DNI: 46778899</p>
            <p>Descripción: Sesiones fonoaudiología</p>
            <p>Cantidad: 4</p>
            <p>Precio Unit.: 10000,00</p>
            <p>Importe Total: 40000,00</p>
        ');

        $wizard = Livewire::test(InvoiceDirectory::class)
            ->call('create')
            ->set('invoiceUpload', $invoicePdf)
            ->call('verifyUpload')
            ->assertSee('Este paciente no tiene ninguna autorización cargada en su ficha')
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 1)
            ->assertHasErrors('form.authorization_id');

        // Quick-auth inline creates authorization without leaving /facturas, then Step 2 skips attendance because os_req_planilla = false.
        $wizard->call('openQuickAuth')
            ->assertSet('showQuickAuth', true)
            ->set('quickAuth.from', '2026-01-01')
            ->set('quickAuth.to', '2026-12-31')
            ->set('quickAuth.service', 'Fonoaudiología ambulatoria')
            ->call('saveQuickAuth')
            ->assertSet('showQuickAuth', false)
            ->assertSee('cargada y vinculada')
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 2)
            ->assertSee('opcional según obra social')
            ->assertSee('cada 6 mes(es)')
            ->call('nextWizardStep')
            ->assertSet('wizardStep', 3)
            ->assertSet('initialPresentation.channel', 'whatsapp')
            ->assertSet('initialPresentation.destination', '+54 9 11 5555-0000')
            ->set('registerPresentationNow', true)
            ->call('save')
            ->assertHasNoErrors();

        $saved = Factura::where('fac_numero', '00000950')->firstOrFail();
        $this->assertSame('presentada', $saved->fac_estado);
        $this->assertSame('whatsapp', $saved->presentaciones()->firstOrFail()->pre_canal);
        $this->assertSame(1, Autorizacion::where('aut_pac_id', $noAuthPatient->pac_id)->count());
    }
}
