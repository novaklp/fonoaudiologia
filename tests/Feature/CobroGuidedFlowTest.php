<?php

namespace Tests\Feature;

use App\Livewire\CollectionDirectory;
use App\Models\Clinica;
use App\Models\CobroBancario;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\CobroExtractorService;
use App\Services\CobroMatcherService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CobroGuidedFlowTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Usuario
    {
        return Usuario::create([
            'usu_nombre' => 'Admin Guiado QA',
            'usu_email' => 'admin-guiado@example.test',
            'usu_password' => 'CobrosGuiadoQA123!',
            'usu_rol' => 'admin',
            'usu_activo' => true,
        ]);
    }

    private function professional(): Usuario
    {
        return Usuario::create([
            'usu_nombre' => 'Profesional Guiado QA',
            'usu_email' => 'prof-guiado@example.test',
            'usu_password' => 'CobrosGuiadoQA123!',
            'usu_rol' => 'profesional',
            'usu_activo' => true,
        ]);
    }

    private function seedInvoice(
        ObraSocial $os,
        Clinica $clinic,
        string $patientName,
        string $number,
        string $period,
        string $amount
    ): Factura {
        $patient = Paciente::create([
            'pac_codigo' => 'PAC-'.substr(md5($patientName.$number), 0, 6),
            'pac_nombre_completo' => $patientName,
            'pac_dni' => (string) random_int(50000000, 59999999),
            'pac_cli_id' => $clinic->cli_id,
            'pac_os_id' => $os->os_id,
            'pac_sesiones_autorizadas' => 8,
            'pac_estado' => 'activo',
        ]);

        return app(InvoiceService::class)->register([
            'institutional' => false,
            'patient_id' => $patient->pac_id,
            'clinic_id' => $clinic->cli_id,
            'coverage_id' => $os->os_id,
            'point' => '2',
            'number' => $number,
            'issued_on' => $period.'-28',
            'period' => $period,
            'sessions' => '1',
            'unit_value' => $amount,
            'amount' => $amount,
            'percentage' => '100',
            'description' => 'Prestación fonoaudiológica QA',
        ], (string) Str::uuid());
    }

    private function fakePdf(string $name = 'orden-pago.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n");
    }

    public function test_extractor_handles_missing_api_key_http_errors_and_invalid_json(): void
    {
        $this->actingAs($this->admin());
        $file = $this->fakePdf();

        config(['services.gemini.api_key' => '']);
        $resMissing = app(CobroExtractorService::class)->extract($file);
        $this->assertFalse($resMissing['ok']);
        $this->assertStringContainsString('GEMINI_API_KEY', (string) $resMissing['error']);

        config(['services.gemini.api_key' => 'fake-test-key', 'services.gemini.model' => 'gemini-2.5-flash']);
        Http::fakeSequence()
            ->push(['error' => 'rate limit'], 429)
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'esto no es json']]]]]], 200);

        $res429 = app(CobroExtractorService::class)->extract($file);
        $this->assertFalse($res429['ok']);
        $this->assertStringContainsString('429', (string) $res429['error']);

        $resBadJson = app(CobroExtractorService::class)->extract($file);
        $this->assertFalse($resBadJson['ok']);
        $this->assertStringContainsString('JSON', (string) $resBadJson['error']);
    }

    public function test_extractor_parses_valid_gemini_response_into_exact_decimals(): void
    {
        $this->actingAs($this->admin());
        config(['services.gemini.api_key' => 'fake-test-key', 'services.gemini.model' => 'gemini-2.5-flash']);

        Http::fake(['*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'tipo_documento' => 'orden_pago_pdf',
                            'fecha_acreditacion' => '2026-12-09',
                            'banco' => 'BNA',
                            'emisor_nombre' => 'O.S.P.E.S.G.Y P.E.',
                            'emisor_cuit' => '30-63150328-0',
                            'referencia_bancaria' => 'OP.7038495',
                            'nro_op_oficial' => '482816',
                            'nro_facturas_mencionadas' => ['0002-00000184', 'FC 185'],
                            'importe_bruto' => 320000.5,
                            'retencion' => 0,
                            'importe_neto' => 320000.5,
                            'observaciones_detectadas' => 'Liquidación mensual',
                        ]),
                    ]],
                ],
            ]],
        ], 200)]);

        $res = app(CobroExtractorService::class)->extract($this->fakePdf());
        $this->assertTrue($res['ok']);
        $this->assertSame('orden_pago_pdf', $res['data']['tipo_documento']);
        $this->assertSame('30631503280', $res['data']['emisor_cuit']);
        $this->assertSame('320000.50', $res['data']['importe_bruto']);
        $this->assertSame('0.00', $res['data']['retencion']);
        $this->assertSame('320000.50', $res['data']['importe_neto']);
        $this->assertSame(['0002-00000184', 'FC 185'], $res['data']['nro_facturas_mencionadas']);
    }

    public function test_matcher_resolves_direct_invoice_cuit_alias_and_subset_sum_with_patient_hint(): void
    {
        $this->actingAs($this->admin());

        $clinic = Clinica::create([
            'cli_nombre' => 'Clínica Senderos',
            'cli_es_propio' => false,
            'cli_porcentaje_comision' => '25.00',
        ]);
        $ospesgype = ObraSocial::create([
            'os_nombre' => 'OSPESGYPE',
            'os_cuit' => '30-63150328-0',
            'os_porcentaje_facturacion' => '100.00',
            'os_presentacion_canal' => 'portal',
            'os_requiere_recibo' => false,
        ]);
        $andar = ObraSocial::create([
            'os_nombre' => 'ANDAR (OSVVRA)',
            'os_cuit' => '30-69349438-5',
            'os_porcentaje_facturacion' => '100.00',
            'os_presentacion_canal' => 'portal',
            'os_requiere_recibo' => true,
            'os_plazo_recibo_horas' => 48,
            'os_recibo_canal' => 'portal',
            'os_recibo_destino' => 'https://www.andar.org.ar/facturas/index.php',
        ]);

        $f184 = $this->seedInvoice($ospesgype, $clinic, 'Fleitas Medina Bastian', '184', '2026-07', '150000.00');
        $f185 = $this->seedInvoice($ospesgype, $clinic, 'Fleitas Medina Bastian', '185', '2026-08', '170000.00');
        $fOther = $this->seedInvoice($ospesgype, $clinic, 'Otro Paciente', '186', '2026-06', '150000.00');
        $fAndar = $this->seedInvoice($andar, $clinic, 'Contreras Cruz Liam Yair', '203', '2026-10', '174125.04');

        $matcher = app(CobroMatcherService::class);

        // 1. Direct invoice number match (unpadded '203' matches '0002-00000203')
        $direct = $matcher->match([
            'emisor_cuit' => null,
            'emisor_nombre' => 'VIAJANTES',
            'nro_facturas_mencionadas' => ['203'],
            'importe_bruto' => '174125.04',
            'importe_neto' => '174125.04',
            'referencia_bancaria' => null,
            'observaciones_detectadas' => null,
        ]);
        $this->assertSame('exacto', $direct['confidence']);
        $this->assertSame($andar->os_id, $direct['coverage_id']);
        $this->assertSame([$fAndar->fac_id], $direct['suggested_invoice_ids']);

        // 2. Subset sum with alias (O.S.P.E.S.G.Y P.E.) + patient surname hint (FLEITAS)
        $subset = $matcher->match([
            'emisor_cuit' => null,
            'emisor_nombre' => 'O.S.P.E.S.G.Y P.E.',
            'nro_facturas_mencionadas' => [],
            'importe_bruto' => '320000.00',
            'importe_neto' => '320000.00',
            'referencia_bancaria' => 'TRANSF FLEITAS',
            'observaciones_detectadas' => null,
        ]);
        $this->assertSame('suma_exacta', $subset['confidence']);
        $this->assertSame($ospesgype->os_id, $subset['coverage_id']);
        $this->assertEqualsCanonicalizing([$f184->fac_id, $f185->fac_id], $subset['suggested_invoice_ids']);
        $this->assertNotContains($fOther->fac_id, $subset['suggested_invoice_ids']);

        // 3. Unmatched amount still identifies OS and returns pending invoices + difference
        $unmatched = $matcher->match([
            'emisor_cuit' => '30631503280',
            'emisor_nombre' => null,
            'nro_facturas_mencionadas' => [],
            'importe_bruto' => '99999.00',
            'importe_neto' => '99999.00',
            'referencia_bancaria' => null,
            'observaciones_detectadas' => null,
        ]);
        $this->assertSame('sin_coincidencia', $unmatched['confidence']);
        $this->assertSame($ospesgype->os_id, $unmatched['coverage_id']);
        $this->assertSame([], $unmatched['suggested_invoice_ids']);
        $this->assertCount(3, $unmatched['pending_invoices']);
        $this->assertSame('99999.00', $unmatched['difference_display']);
    }

    public function test_analyze_endpoint_enforces_auth_and_returns_no_store_json(): void
    {
        $file = $this->fakePdf();

        $this->post('/cobros/analizar', ['file' => $file])->assertRedirect('/ingresar');

        $this->actingAs($this->professional())
            ->post('/cobros/analizar', ['file' => $file])
            ->assertForbidden();

        config(['services.gemini.api_key' => 'fake-test-key', 'services.gemini.model' => 'gemini-2.5-flash']);
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'tipo_documento' => 'transferencia_bancaria',
                'fecha_acreditacion' => '2026-12-09',
                'banco' => 'BNA',
                'emisor_nombre' => 'OSDE',
                'emisor_cuit' => '30546741253',
                'referencia_bancaria' => 'OP-123',
                'nro_op_oficial' => null,
                'nro_facturas_mencionadas' => [],
                'importe_bruto' => 115312.00,
                'retencion' => 0,
                'importe_neto' => 115312.00,
                'observaciones_detectadas' => null,
            ])]]]]],
        ], 200)]);

        $response = $this->actingAs($this->admin())
            ->post('/cobros/analizar', ['file' => $this->fakePdf()]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('extracted.banco', 'BNA')
            ->assertJsonPath('extracted.importe_bruto', '115312.00');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_livewire_one_step_guided_flow_saves_atomically_and_rolls_back_on_error(): void
    {
        Storage::fake('documents');
        $admin = $this->admin();
        $this->actingAs($admin);

        $clinic = Clinica::create([
            'cli_nombre' => 'Clínica Senderos',
            'cli_es_propio' => false,
            'cli_porcentaje_comision' => '25.00',
        ]);
        $andar = ObraSocial::create([
            'os_nombre' => 'ANDAR (OSVVRA)',
            'os_cuit' => '30-69349438-5',
            'os_porcentaje_facturacion' => '100.00',
            'os_presentacion_canal' => 'portal',
            'os_requiere_recibo' => true,
            'os_plazo_recibo_horas' => 48,
            'os_recibo_canal' => 'portal',
            'os_recibo_destino' => 'https://www.andar.org.ar/facturas/index.php',
        ]);
        $invoice = $this->seedInvoice($andar, $clinic, 'Contreras Cruz Liam Yair', '203', '2026-10', '174125.04');

        config(['services.gemini.api_key' => 'fake-test-key', 'services.gemini.model' => 'gemini-2.5-flash']);
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'tipo_documento' => 'orden_pago_pdf',
                'fecha_acreditacion' => '2026-12-09',
                'banco' => 'BNA',
                'emisor_nombre' => 'ANDAR',
                'emisor_cuit' => '30693494385',
                'referencia_bancaria' => 'OP.7038495',
                'nro_op_oficial' => '482816',
                'nro_facturas_mencionadas' => ['203'],
                'importe_bruto' => 174125.04,
                'retencion' => 0,
                'importe_neto' => 174125.04,
                'observaciones_detectadas' => 'Pago OP 482816',
            ])]]]]],
        ], 200)]);

        // 1. Atomic rollback when gross is lower than selected invoice
        Livewire::actingAs($admin)
            ->test(CollectionDirectory::class)
            ->call('create')
            ->set('form.coverage_id', (string) $andar->os_id)
            ->set('form.bank', 'BNA')
            ->set('form.accredited_at', '2026-12-09T12:00')
            ->set('form.op', 'OP-ROLLBACK')
            ->set('form.gross', '100000.00')
            ->set('form.withheld', '0.00')
            ->set('form.net', '100000.00')
            ->set('createSelectedInvoices', [(string) $invoice->fac_id])
            ->call('save')
            ->assertHasErrors();

        $this->assertSame(0, CobroBancario::count());
        $this->assertSame(0, CobroImputacion::count());
        $this->assertSame('emitida', $invoice->fresh()->fac_estado);

        // 2. Full 1-step guided upload -> analyze (no auto-save) -> confirm save
        $component = Livewire::actingAs($admin)
            ->test(CollectionDirectory::class)
            ->call('create')
            ->set('guidedUpload', $this->fakePdf('op-andar-482816.pdf'));

        // Never auto-saved on upload
        $this->assertSame(0, CobroBancario::count());

        $component
            ->assertSet('form.coverage_id', (string) $andar->os_id)
            ->assertSet('form.bank', 'BNA')
            ->assertSet('form.op', 'OP.7038495')
            ->assertSet('form.reference', '482816')
            ->assertSet('form.gross', '174125.04')
            ->assertSet('createSelectedInvoices', [(string) $invoice->fac_id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, CobroBancario::count());
        $this->assertSame(1, CobroImputacion::count());
        $this->assertSame('cobrada', $invoice->fresh()->fac_estado);
        $this->assertSame(1, ReciboCobro::where('rec_fac_id', $invoice->fac_id)->count());

        $cobro = CobroBancario::firstOrFail();
        $this->assertSame('0.00', $cobro->disponible);
        $this->assertCount(1, $cobro->getMedia('original'));
    }
}
