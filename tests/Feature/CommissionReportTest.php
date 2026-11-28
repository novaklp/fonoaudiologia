<?php

namespace Tests\Feature;

use App\Livewire\CommissionReport;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\CobroImputacion;
use App\Models\ComisionDetalle;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\CommissionReportService;
use App\Services\CommissionService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CommissionReportTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create([
            'usu_nombre' => 'Auditor QA',
            'usu_email' => 'auditor@example.test',
            'usu_password' => 'SoloQA123456!',
            'usu_rol' => 'admin',
            'usu_activo' => true,
        ]);
        $this->actingAs($user);

        $senderos = Clinica::create(['cli_nombre' => 'Senderos QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $citbe = Clinica::create(['cli_nombre' => 'CITBE QA', 'cli_porcentaje_comision' => '30', 'cli_es_propio' => false]);
        $emptyClinic = Clinica::create(['cli_nombre' => 'Meraki Sin Movimientos', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);

        $os = ObraSocial::create([
            'os_nombre' => 'Obra Social Auditoría',
            'os_requiere_recibo' => false,
            'os_porcentaje_facturacion' => '100',
        ]);

        $senderosInvoices = [];
        foreach ([1, 2] as $number) {
            $patient = Paciente::create([
                'pac_codigo' => 'AUD-S-'.$number,
                'pac_dni' => '9810000'.$number,
                'pac_nombre_completo' => 'Paciente Senderos '.$number,
                'pac_cli_id' => $senderos->cli_id,
                'pac_os_id' => $os->os_id,
                'pac_estado' => 'activo',
            ]);
            $senderosInvoices[] = app(InvoiceService::class)->register([
                'institutional' => false,
                'patient_id' => $patient->pac_id,
                'clinic_id' => $senderos->cli_id,
                'coverage_id' => $os->os_id,
                'point' => '1',
                'number' => '10'.$number,
                'issued_on' => '2026-01-10',
                'period' => '2026-01',
                'sessions' => '4',
                'unit_value' => '100.00',
                'amount' => '400.00',
                'percentage' => '100',
                'description' => 'Sesiones Senderos '.$number,
            ], (string) Str::uuid());
        }

        // Factura emitida pendiente de cobro y NC anulada no deben entrar como pendientes de comisión.
        $patientPendingCollection = Paciente::create([
            'pac_codigo' => 'AUD-S-3',
            'pac_dni' => '98100003',
            'pac_nombre_completo' => 'Paciente No Cobrado',
            'pac_cli_id' => $senderos->cli_id,
            'pac_os_id' => $os->os_id,
            'pac_estado' => 'activo',
        ]);
        app(InvoiceService::class)->register([
            'institutional' => false,
            'patient_id' => $patientPendingCollection->pac_id,
            'clinic_id' => $senderos->cli_id,
            'coverage_id' => $os->os_id,
            'point' => '1',
            'number' => '103',
            'issued_on' => '2026-01-12',
            'period' => '2026-01',
            'sessions' => '2',
            'unit_value' => '100.00',
            'amount' => '200.00',
            'percentage' => '100',
            'description' => 'Emitida sin cobro',
        ], (string) Str::uuid());

        $patientCitbe = Paciente::create([
            'pac_codigo' => 'AUD-C-1',
            'pac_dni' => '98200001',
            'pac_nombre_completo' => 'Paciente CITBE 1',
            'pac_cli_id' => $citbe->cli_id,
            'pac_os_id' => $os->os_id,
            'pac_estado' => 'activo',
        ]);
        $citbeInvoice = app(InvoiceService::class)->register([
            'institutional' => false,
            'patient_id' => $patientCitbe->pac_id,
            'clinic_id' => $citbe->cli_id,
            'coverage_id' => $os->os_id,
            'point' => '1',
            'number' => '201',
            'issued_on' => '2026-01-15',
            'period' => '2026-01',
            'sessions' => '3',
            'unit_value' => '100.00',
            'amount' => '300.00',
            'percentage' => '100',
            'description' => 'Sesiones CITBE',
        ], (string) Str::uuid());

        $bank = app(CollectionService::class)->register([
            'coverage_id' => $os->os_id,
            'bank' => 'Banco Auditoría',
            'accredited_at' => '2026-01-20T10:00',
            'op' => 'AUD-OP-1',
            'gross' => '1100.00',
            'withheld' => '110.00',
            'net' => '990.00',
        ], (string) Str::uuid());

        app(CollectionService::class)->allocate($bank->cob_id, [
            ['invoice_id' => $senderosInvoices[0]->fac_id],
            ['invoice_id' => $senderosInvoices[1]->fac_id],
            ['invoice_id' => $citbeInvoice->fac_id],
        ], (string) Str::uuid());

        $commissionService = app(CommissionService::class);
        $input = [
            'clinic_id' => $senderos->cli_id,
            'date' => '2026-01-25',
            'reference' => 'HOJA-01',
            'items' => [
                ['invoice_id' => $senderosInvoices[0]->fac_id, 'net_base' => '360.00', 'amount' => '90.00'],
            ],
        ];
        $settlement = $commissionService->register($input, $commissionService->preview($input)['version'], (string) Str::uuid(), true);

        return compact('user', 'senderos', 'citbe', 'emptyClinic', 'os', 'senderosInvoices', 'citbeInvoice', 'bank', 'settlement');
    }

    private function snapshot(array $filters = []): array
    {
        return app(CommissionReportService::class)->snapshot($filters);
    }

    public function test_paid_vs_pending_totals_historical_context_and_no_writes(): void
    {
        $data = $this->fixture();
        // Cambiar nombre y % actual de la clínica no debe alterar los datos históricos de rendición ni de FC pendiente.
        $data['senderos']->update(['cli_nombre' => 'Senderos Actualizada', 'cli_porcentaje_comision' => '45']);

        $before = [AuditoriaLog::count(), LiquidacionClinica::count(), ComisionDetalle::count(), Factura::count(), CobroImputacion::count()];
        $s = $this->snapshot();

        $this->assertSame([
            'clinics_count' => 2,
            'settlements_count' => 1,
            'paid_items_count' => 1,
            'paid_total' => '9000',
            'pending_count' => 2,
            'pending_gross' => '70000',
            'pending_with_issue' => 0,
        ], $s['totals']);

        $citbeGroup = $s['groups']->firstWhere('id', $data['citbe']->cli_id);
        $this->assertSame('0', $citbeGroup['paid_total']);
        $this->assertSame(1, $citbeGroup['pending_count']);
        $this->assertSame('30000', $citbeGroup['pending_gross']);
        $this->assertSame('30.00', $citbeGroup['pending'][0]['percentage']);

        $senderosGroup = $s['groups']->firstWhere('id', $data['senderos']->cli_id);
        $this->assertSame('9000', $senderosGroup['paid_total']);
        $this->assertSame(1, $senderosGroup['pending_count']);
        $this->assertSame('40000', $senderosGroup['pending_gross']);
        $this->assertSame('25.00', $senderosGroup['pending'][0]['percentage']);
        $this->assertSame('Senderos QA', $senderosGroup['settlements'][0]['clinic_snapshot']);
        $this->assertSame('25.00', $senderosGroup['settlements'][0]['items'][0]['percentage']);
        $this->assertSame('360.00', $senderosGroup['settlements'][0]['items'][0]['base']);

        $this->get('/reportes/comisiones')
            ->assertOk()
            ->assertSee('Auditoría de comisiones por clínica')
            ->assertSee('HOJA-01')
            ->assertSee('25.00 % histórico')
            ->assertSee('30.00 % histórico')
            ->assertDontSee('aria-label="Clínica Meraki Sin Movimientos"', false);

        $this->assertSame($before, [AuditoriaLog::count(), LiquidacionClinica::count(), ComisionDetalle::count(), Factura::count(), CobroImputacion::count()]);
    }

    public function test_filters_by_clinic_and_settlement_dates(): void
    {
        $data = $this->fixture();

        // Filtrar explícitamente clínica sin movimientos la incluye vacía.
        $empty = $this->snapshot(['clinic' => (string) $data['emptyClinic']->cli_id]);
        $this->assertSame(1, $empty['totals']['clinics_count']);
        $this->assertSame('0', $empty['totals']['paid_total']);
        $this->assertSame(0, $empty['totals']['pending_count']);

        // El filtro de fechas filtra rendiciones pagadas sin ocultar las FC cobradas pendientes de esa clínica.
        $outOfDateRange = $this->snapshot(['clinic' => (string) $data['senderos']->cli_id, 'from' => '2026-02-01', 'to' => '2026-02-28']);
        $this->assertSame(0, $outOfDateRange['totals']['settlements_count']);
        $this->assertSame('0', $outOfDateRange['totals']['paid_total']);
        $this->assertSame(1, $outOfDateRange['totals']['pending_count']);
        $this->assertSame('40000', $outOfDateRange['totals']['pending_gross']);

        $inDateRange = $this->snapshot(['clinic' => (string) $data['senderos']->cli_id, 'from' => '2026-01-25', 'to' => '2026-01-25']);
        $this->assertSame(1, $inDateRange['totals']['settlements_count']);
        $this->assertSame('9000', $inDateRange['totals']['paid_total']);
    }

    public function test_missing_historical_percentage_is_flagged_and_never_uses_catalog_percentage(): void
    {
        $data = $this->fixture();
        $pendingInvoice = $data['senderosInvoices'][1];
        $context = $pendingInvoice->fac_contexto;
        unset($context['porcentaje_comision_sede']);
        $pendingInvoice->update(['fac_contexto' => $context]);

        $s = $this->snapshot(['clinic' => (string) $data['senderos']->cli_id]);
        $this->assertSame(1, $s['totals']['pending_with_issue']);
        $row = $s['groups']->first()['pending'][0];
        $this->assertNull($row['percentage']);
        $this->assertStringContainsString('Falta un porcentaje histórico válido', $row['issue']);
    }

    public function test_invalid_filters_are_rejected_without_falling_back_to_all_data(): void
    {
        $this->fixture();
        foreach ([['from' => 'fecha'], ['to' => '2026-02-30'], ['from' => '2026-02-10', 'to' => '2026-01-01'], ['clinic' => '999999'], ['clinic' => ['1']]] as $filters) {
            try {
                $this->snapshot($filters);
                $this->fail('Debe rechazar filtro inválido');
            } catch (ValidationException) {
                $this->assertSame(1, LiquidacionClinica::count());
            }
        }

        $this->get('/reportes/comisiones/pdf?from=2026-02-10&to=2026-01-01')->assertSessionHasErrors('to');

        Livewire::test(CommissionReport::class)
            ->set('from', '2026-02-10')
            ->set('to', '2026-01-01')
            ->assertHasErrors('to')
            ->assertSee('debe ser una fecha igual o posterior')
            ->assertDontSee('validation.after_or_equal')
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

        $pdf = $this->get('/reportes/comisiones/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $user->update(['usu_rol' => 'profesional']);
        $this->get('/reportes/comisiones')->assertOk();
        $this->get('/reportes/comisiones/pdf')->assertOk();

        $user->update(['usu_activo' => false]);
        $this->get('/reportes/comisiones')->assertRedirect('/ingresar');
        $this->get('/reportes/comisiones/pdf')->assertRedirect('/ingresar');

        auth()->logout();
        $this->get('/reportes/comisiones')->assertRedirect('/ingresar');
        $this->get('/reportes/comisiones/pdf')->assertRedirect('/ingresar');
    }
}
