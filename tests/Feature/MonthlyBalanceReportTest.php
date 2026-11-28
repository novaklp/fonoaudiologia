<?php

namespace Tests\Feature;

use App\Livewire\MonthlyBalanceReport;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use App\Services\MonthlyBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MonthlyBalanceReportTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create([
            'usu_nombre' => 'Balanza QA',
            'usu_email' => 'balanza@example.test',
            'usu_password' => 'SoloQA123456!',
            'usu_rol' => 'admin',
            'usu_activo' => true,
        ]);
        $this->actingAs($user);

        $clinicA = Clinica::create(['cli_nombre' => 'Senderos Balanza', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $clinicInst = Clinica::create(['cli_nombre' => 'ETP Institucional', 'cli_porcentaje_comision' => '0', 'cli_es_propio' => true]);

        $osA = ObraSocial::create(['os_nombre' => 'Cobertura A', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $osB = ObraSocial::create(['os_nombre' => 'Cobertura B', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);

        $patient = Paciente::create([
            'pac_codigo' => 'BAL-1',
            'pac_dni' => '98500001',
            'pac_nombre_completo' => 'Paciente Balanza',
            'pac_cli_id' => $clinicA->cli_id,
            'pac_os_id' => $osA->os_id,
            'pac_estado' => 'activo',
        ]);

        $invoiceService = app(InvoiceService::class);
        $collectionService = app(CollectionService::class);

        // Período 2026-02: 1 ambulatoria cobrada ($300.50), 1 ambulatoria observada ($150.25), 1 institucional pendiente ($500.00).
        $fcAmbPaid = $invoiceService->register([
            'institutional' => false,
            'patient_id' => $patient->pac_id,
            'clinic_id' => $clinicA->cli_id,
            'coverage_id' => $osA->os_id,
            'point' => '1',
            'number' => '301',
            'issued_on' => '2026-02-10',
            'period' => '2026-02',
            'sessions' => '3',
            'unit_value' => '100.17',
            'amount' => '300.50',
            'percentage' => '100',
            'description' => 'Amb cobrada feb',
        ], (string) Str::uuid());

        $fcAmbObs = $invoiceService->register([
            'institutional' => false,
            'patient_id' => $patient->pac_id,
            'clinic_id' => $clinicA->cli_id,
            'coverage_id' => $osA->os_id,
            'point' => '1',
            'number' => '302',
            'issued_on' => '2026-02-12',
            'period' => '2026-02',
            'sessions' => '1',
            'unit_value' => '150.25',
            'amount' => '150.25',
            'percentage' => '100',
            'description' => 'Amb observada feb',
        ], (string) Str::uuid());
        $invoiceService->present($fcAmbObs->fac_id, [
            'date' => '2026-02-14T10:00',
            'channel' => 'portal',
            'status' => 'observada',
            'destination' => 'Portal QA',
            'notes' => 'Falta planilla',
        ], InvoiceService::version($fcAmbObs));

        $fcInstPending = $invoiceService->register([
            'institutional' => true,
            'clinic_id' => $clinicInst->cli_id,
            'coverage_id' => $osB->os_id,
            'point' => '1',
            'number' => '303',
            'issued_on' => '2026-02-15',
            'period' => '2026-02',
            'sessions' => '5',
            'unit_value' => '100.00',
            'amount' => '500.00',
            'percentage' => '100',
            'description' => 'ETP pendiente feb',
        ], (string) Str::uuid());

        // Período 2026-01: 1 institucional cobrada ($400.00) y 1 ambulatoria anulada por NC (excluida).
        $fcInstPaid = $invoiceService->register([
            'institutional' => true,
            'clinic_id' => $clinicInst->cli_id,
            'coverage_id' => $osB->os_id,
            'point' => '1',
            'number' => '304',
            'issued_on' => '2026-01-20',
            'period' => '2026-01',
            'sessions' => '4',
            'unit_value' => '100.00',
            'amount' => '400.00',
            'percentage' => '100',
            'description' => 'ETP cobrada ene',
        ], (string) Str::uuid());

        $fcVoided = $invoiceService->register([
            'institutional' => false,
            'patient_id' => $patient->pac_id,
            'clinic_id' => $clinicA->cli_id,
            'coverage_id' => $osA->os_id,
            'point' => '1',
            'number' => '305',
            'issued_on' => '2026-01-21',
            'period' => '2026-01',
            'sessions' => '2',
            'unit_value' => '100.00',
            'amount' => '200.00',
            'percentage' => '100',
            'description' => 'Amb anulada por NC',
        ], (string) Str::uuid());
        $invoiceService->credit($fcVoided->fac_id, [
            'point' => '1',
            'number' => '901',
            'issued_on' => '2026-01-25',
            'description' => 'Anulación total por error de carga',
        ], (string) Str::uuid());

        $bankA = $collectionService->register([
            'coverage_id' => $osA->os_id,
            'bank' => 'Banco A',
            'accredited_at' => '2026-02-20T10:00',
            'op' => 'BAL-OP-A',
            'gross' => '300.50',
            'withheld' => '0.00',
            'net' => '300.50',
        ], (string) Str::uuid());
        $collectionService->allocate($bankA->cob_id, [['invoice_id' => $fcAmbPaid->fac_id]], (string) Str::uuid());

        $bankB = $collectionService->register([
            'coverage_id' => $osB->os_id,
            'bank' => 'Banco B',
            'accredited_at' => '2026-02-05T10:00',
            'op' => 'BAL-OP-B',
            'gross' => '400.00',
            'withheld' => '0.00',
            'net' => '400.00',
        ], (string) Str::uuid());
        $collectionService->allocate($bankB->cob_id, [['invoice_id' => $fcInstPaid->fac_id]], (string) Str::uuid());

        return compact('user', 'clinicA', 'clinicInst', 'osA', 'osB', 'fcAmbPaid', 'fcAmbObs', 'fcInstPending', 'fcInstPaid', 'fcVoided');
    }

    private function snapshot(array $filters = []): array
    {
        return app(MonthlyBalanceService::class)->snapshot($filters);
    }

    public function test_monthly_balance_separates_ambulatory_etp_excludes_nc_and_does_not_write(): void
    {
        $this->fixture();
        $before = [AuditoriaLog::count(), Factura::count(), CobroImputacion::count()];

        $s = $this->snapshot();

        $this->assertSame(2, $s['totals']['periods_count']);
        $this->assertSame('30050', $s['totals']['amb_collected']);
        $this->assertSame('15025', $s['totals']['amb_pending']);
        $this->assertSame('45075', $s['totals']['amb_total']);
        $this->assertSame('40000', $s['totals']['inst_collected']);
        $this->assertSame('50000', $s['totals']['inst_pending']);
        $this->assertSame('90000', $s['totals']['inst_total']);
        $this->assertSame('70050', $s['totals']['total_collected']);
        $this->assertSame('65025', $s['totals']['total_pending']);
        $this->assertSame('135075', $s['totals']['total_invoiced']);
        $this->assertSame(4, $s['totals']['total_count']);
        $this->assertSame(1, $s['totals']['observed_count']);

        $this->assertSame('2026-02', $s['rows'][0]['period']);
        $this->assertSame('2026-01', $s['rows'][1]['period']);
        $this->assertSame('40000', $s['rows'][1]['inst_collected']);
        $this->assertSame('0', $s['rows'][1]['amb_total']);

        $this->get('/reportes/balanza')
            ->assertOk()
            ->assertSee('Balanza mensual')
            ->assertSee('1.350,75')
            ->assertSee('2026-02')
            ->assertSee('2026-01');

        $this->assertSame($before, [AuditoriaLog::count(), Factura::count(), CobroImputacion::count()]);
    }

    public function test_filters_by_period_coverage_and_clinic(): void
    {
        $data = $this->fixture();

        $onlyFeb = $this->snapshot(['from' => '2026-02', 'to' => '2026-02']);
        $this->assertSame(1, $onlyFeb['totals']['periods_count']);
        $this->assertSame('95075', $onlyFeb['totals']['total_invoiced']);

        $onlyInst = $this->snapshot(['clinic' => (string) $data['clinicInst']->cli_id, 'coverage' => (string) $data['osB']->os_id]);
        $this->assertSame('90000', $onlyInst['totals']['inst_total']);
        $this->assertSame('0', $onlyInst['totals']['amb_total']);

        $empty = $this->snapshot(['from' => '2027-01', 'to' => '2027-02']);
        $this->assertSame(0, $empty['totals']['periods_count']);
        $this->assertSame('0', $empty['totals']['total_invoiced']);
    }

    public function test_invalid_filters_are_rejected_without_fallback_and_can_be_cleared(): void
    {
        $this->fixture();
        foreach ([['from' => '2026-13'], ['to' => 'enero'], ['from' => '2026-05', 'to' => '2026-01'], ['coverage' => '999999'], ['clinic' => '999999'], ['from' => ['2026-01']]] as $filters) {
            try {
                $this->snapshot($filters);
                $this->fail('Debe rechazar filtro inválido');
            } catch (ValidationException) {
                $this->assertSame(6, Factura::count());
            }
        }

        $this->get('/reportes/balanza/pdf?from=2026-05&to=2026-01')->assertSessionHasErrors('to');

        Livewire::test(MonthlyBalanceReport::class)
            ->set('from', '2026-05')
            ->set('to', '2026-01')
            ->assertHasErrors('to')
            ->assertSee('El período hasta debe ser igual o posterior al período desde.')
            ->assertDontSee('Descargar PDF')
            ->assertSee('Revisá los filtros indicados')
            ->call('clearFilters')
            ->assertHasNoErrors()
            ->assertSet('from', '')
            ->assertSee('Descargar PDF');
    }

    public function test_pdf_export_and_role_authorization(): void
    {
        $data = $this->fixture();
        $user = $data['user'];

        $pdf = $this->get('/reportes/balanza/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $user->update(['usu_rol' => 'profesional']);
        $this->get('/reportes/balanza')->assertOk();
        $this->get('/reportes/balanza/pdf')->assertOk();

        $user->update(['usu_activo' => false]);
        $this->get('/reportes/balanza')->assertRedirect('/ingresar');
        $this->get('/reportes/balanza/pdf')->assertRedirect('/ingresar');

        auth()->logout();
        $this->get('/reportes/balanza')->assertRedirect('/ingresar');
        $this->get('/reportes/balanza/pdf')->assertRedirect('/ingresar');
    }
}
