<?php

namespace Tests\Feature;

use App\Livewire\MasterWorkbookReport;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\CommissionService;
use App\Services\InvoiceService;
use App\Services\MasterWorkbookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class MasterWorkbookTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create([
            'usu_nombre' => 'Excel QA',
            'usu_email' => 'excel@example.test',
            'usu_password' => 'SoloQA123456!',
            'usu_rol' => 'admin',
            'usu_activo' => true,
        ]);
        $this->actingAs($user);

        $clinicAmb = Clinica::create(['cli_nombre' => 'Senderos Excel', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $clinicInst = Clinica::create(['cli_nombre' => 'ETP Institucional', 'cli_porcentaje_comision' => '0', 'cli_es_propio' => true]);
        $os = ObraSocial::create(['os_nombre' => 'Cobertura Excel', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);

        // Nombre comenzando con '=' para comprobar protección anti-inyección de fórmulas.
        $patient = Paciente::create([
            'pac_codigo' => 'XLS-1',
            'pac_dni' => '98900001',
            'pac_nombre_completo' => '=1+1 Paciente Seguro',
            'pac_cli_id' => $clinicAmb->cli_id,
            'pac_os_id' => $os->os_id,
            'pac_estado' => 'activo',
        ]);

        $invoiceService = app(InvoiceService::class);
        $collectionService = app(CollectionService::class);
        $commissionService = app(CommissionService::class);

        $fcAmbPaid = $invoiceService->register([
            'institutional' => false,
            'patient_id' => $patient->pac_id,
            'clinic_id' => $clinicAmb->cli_id,
            'coverage_id' => $os->os_id,
            'point' => '1',
            'number' => '401',
            'issued_on' => '2026-01-10',
            'period' => '2026-01',
            'sessions' => '2',
            'unit_value' => '100.00',
            'amount' => '200.00',
            'percentage' => '100',
            'description' => 'Amb pagada',
        ], (string) Str::uuid());

        $fcAmbPending = $invoiceService->register([
            'institutional' => false,
            'patient_id' => $patient->pac_id,
            'clinic_id' => $clinicAmb->cli_id,
            'coverage_id' => $os->os_id,
            'point' => '1',
            'number' => '402',
            'issued_on' => '2026-02-10',
            'period' => '2026-02',
            'sessions' => '1',
            'unit_value' => '150.50',
            'amount' => '150.50',
            'percentage' => '100',
            'description' => 'Amb pendiente',
        ], (string) Str::uuid());

        $fcVoided = $invoiceService->register([
            'institutional' => false,
            'patient_id' => $patient->pac_id,
            'clinic_id' => $clinicAmb->cli_id,
            'coverage_id' => $os->os_id,
            'point' => '1',
            'number' => '403',
            'issued_on' => '2026-02-11',
            'period' => '2026-02',
            'sessions' => '1',
            'unit_value' => '999.00',
            'amount' => '999.00',
            'percentage' => '100',
            'description' => 'Anulada excluida',
        ], (string) Str::uuid());
        $invoiceService->credit($fcVoided->fac_id, [
            'point' => '1',
            'number' => '9902',
            'issued_on' => '2026-02-12',
            'description' => 'NC anulación',
        ], (string) Str::uuid());

        $fcInst = $invoiceService->register([
            'institutional' => true,
            'clinic_id' => $clinicInst->cli_id,
            'coverage_id' => $os->os_id,
            'point' => '1',
            'number' => '404',
            'issued_on' => '2026-02-15',
            'period' => '2026-02',
            'sessions' => '5',
            'unit_value' => '100.00',
            'amount' => '500.00',
            'percentage' => '100',
            'description' => 'ETP pendiente',
        ], (string) Str::uuid());

        $bank = $collectionService->register([
            'coverage_id' => $os->os_id,
            'bank' => 'Banco Excel',
            'accredited_at' => '2026-01-25T10:00',
            'op' => 'OP-XLS-1',
            'lot' => 'LOTE-XLS',
            'gross' => '300.00',
            'withheld' => '30.00',
            'net' => '270.00',
        ], (string) Str::uuid());
        $collectionService->allocate($bank->cob_id, [['invoice_id' => $fcAmbPaid->fac_id]], (string) Str::uuid());

        $commInput = [
            'clinic_id' => $clinicAmb->cli_id,
            'date' => '2026-01-26',
            'reference' => '@SUM(A1)',
            'ioma' => '40.00',
            'private' => '10.00',
            'items' => [['invoice_id' => $fcAmbPaid->fac_id, 'net_base' => '180.00', 'amount' => '45.00']],
        ];
        $preview = $commissionService->preview($commInput);
        $commissionService->register($commInput, $preview['version'], (string) Str::uuid(), true);

        return compact('user', 'fcAmbPaid', 'fcAmbPending', 'fcInst', 'bank');
    }

    public function test_workbook_contains_five_sheets_real_formulas_exact_totals_and_formula_injection_protection(): void
    {
        $this->fixture();
        $beforeAudits = AuditoriaLog::count();
        $beforeInvoices = Factura::count();

        $this->get('/reportes/libro-maestro')
            ->assertOk()
            ->assertSee('Libro maestro Excel')
            ->assertSee('Descargar Excel (.xlsx)');

        $response = $this->get('/reportes/libro-maestro/xlsx')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $binary = $response->getContent();
        $this->assertStringStartsWith('PK', $binary);

        $tmp = tempnam(sys_get_temp_dir(), 'gf_xlsx_');
        file_put_contents($tmp, $binary);
        try {
            $spreadsheet = IOFactory::load($tmp);
            $this->assertSame([
                'Resumen Ejecutivo',
                'Universo Ambulatorio',
                'Cobros y Lotes',
                'Liquidaciones Clinicas',
                'ETP Institucional',
            ], $spreadsheet->getSheetNames());

            $summary = $spreadsheet->getSheetByName('Resumen Ejecutivo');
            $this->assertSame("=SUM('Universo Ambulatorio'!H2:H3)", $summary->getCell('B5')->getValue());
            $this->assertEqualsWithDelta(350.50, (float) $summary->getCell('B5')->getCalculatedValue(), 0.001);
            $this->assertEqualsWithDelta(200.00, (float) $summary->getCell('B6')->getCalculatedValue(), 0.001);
            $this->assertEqualsWithDelta(150.50, (float) $summary->getCell('B7')->getCalculatedValue(), 0.001);
            $this->assertEqualsWithDelta(500.00, (float) $summary->getCell('B8')->getCalculatedValue(), 0.001);
            $this->assertEqualsWithDelta(850.50, (float) $summary->getCell('B11')->getCalculatedValue(), 0.001);
            $this->assertEqualsWithDelta(270.00, (float) $summary->getCell('B16')->getCalculatedValue(), 0.001);
            $this->assertEqualsWithDelta(100.00, (float) $summary->getCell('B17')->getCalculatedValue(), 0.001);
            $this->assertEqualsWithDelta(95.00, (float) $summary->getCell('B21')->getCalculatedValue(), 0.001);

            $amb = $spreadsheet->getSheetByName('Universo Ambulatorio');
            // El nombre que empieza con '=' debe almacenarse como string literal, nunca como fórmula.
            $this->assertSame(DataType::TYPE_STRING, $amb->getCell('D2')->getDataType());
            $this->assertSame('=1+1 Paciente Seguro', $amb->getCell('D2')->getValue());
            $this->assertSame('=H2-I2', $amb->getCell('J2')->getValue());
            $this->assertSame('=SUM(H2:H3)', $amb->getCell('H4')->getValue());

            $liq = $spreadsheet->getSheetByName('Liquidaciones Clinicas');
            $this->assertSame(DataType::TYPE_STRING, $liq->getCell('D2')->getDataType());
            $this->assertSame('@SUM(A1)', $liq->getCell('D2')->getValue());
            $this->assertEqualsWithDelta(95.00, (float) $liq->getCell('I2')->getCalculatedValue(), 0.001);

            $spreadsheet->disconnectWorksheets();
        } finally {
            @unlink($tmp);
        }

        $this->assertSame($beforeAudits, AuditoriaLog::count());
        $this->assertSame($beforeInvoices, Factura::count());
    }

    public function test_filters_and_invalid_periods_reject_without_fallback(): void
    {
        $this->fixture();

        $onlyFeb = app(MasterWorkbookService::class)->snapshot(['from' => '2026-02', 'to' => '2026-02']);
        $this->assertSame('15050', $onlyFeb['totals']['amb_invoiced']);
        $this->assertSame('50000', $onlyFeb['totals']['inst_invoiced']);
        $this->assertSame('0', $onlyFeb['totals']['banks_net']);
        $this->assertSame('0', $onlyFeb['totals']['commissions_total']);

        foreach ([['from' => '2026-13'], ['from' => '2026-03', 'to' => '2026-01'], ['from' => ['2026-01']]] as $bad) {
            try {
                app(MasterWorkbookService::class)->snapshot($bad);
                $this->fail('Debe rechazar filtro inválido');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }

        $this->get('/reportes/libro-maestro/xlsx?from=2026-03&to=2026-01')->assertSessionHasErrors('to');

        Livewire::test(MasterWorkbookReport::class)
            ->set('from', '2026-03')
            ->set('to', '2026-01')
            ->assertHasErrors('to')
            ->assertDontSee('Descargar Excel (.xlsx)')
            ->assertSee('Revisá los filtros indicados')
            ->call('clearFilters')
            ->assertHasNoErrors()
            ->assertSee('Descargar Excel (.xlsx)');
    }

    public function test_role_authorization_for_master_workbook(): void
    {
        $data = $this->fixture();
        $user = $data['user'];

        $user->update(['usu_rol' => 'profesional']);
        $this->get('/reportes/libro-maestro')->assertOk();
        $this->get('/reportes/libro-maestro/xlsx')->assertOk();

        $user->update(['usu_activo' => false]);
        $this->get('/reportes/libro-maestro')->assertRedirect('/ingresar');
        $this->get('/reportes/libro-maestro/xlsx')->assertRedirect('/ingresar');

        auth()->logout();
        $this->get('/reportes/libro-maestro')->assertRedirect('/ingresar');
        $this->get('/reportes/libro-maestro/xlsx')->assertRedirect('/ingresar');
    }
}
