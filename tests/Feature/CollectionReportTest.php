<?php

namespace Tests\Feature;

use App\Livewire\CollectionReport;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\CobroBancario;
use App\Models\CobroImputacion;
use App\Models\ComisionDetalle;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\CollectionReportService;
use App\Services\CollectionService;
use App\Services\CommissionService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CollectionReportTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create(['usu_nombre' => 'Reporte QA', 'usu_email' => 'reporte@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $clinic = Clinica::create(['cli_nombre' => 'Sede reporte anterior', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $os = ObraSocial::create(['os_nombre' => 'Cobertura reporte anterior', 'os_requiere_recibo' => true, 'os_porcentaje_facturacion' => '100']);
        $invoices = [];
        foreach ([1, 2] as $number) {
            $p = Paciente::create(['pac_codigo' => 'REP-'.$number, 'pac_dni' => '9700000'.$number, 'pac_nombre_completo' => 'Paciente reporte anterior '.$number, 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);
            $invoices[] = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $p->pac_id, 'clinic_id' => $clinic->cli_id, 'coverage_id' => $os->os_id, 'point' => '9', 'number' => (string) $number, 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '100.30', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Reporte ficticio'], (string) Str::uuid());
        }
        $bank = $this->bank($os, '2026-01-23T14:30');
        app(CollectionService::class)->allocate($bank->cob_id, array_map(fn ($f) => ['invoice_id' => $f->fac_id], $invoices), (string) Str::uuid());

        return [$user, $clinic, $os, $invoices, $bank];
    }

    private function bank(ObraSocial $os, string $date): CobroBancario
    {
        return app(CollectionService::class)->register(['coverage_id' => $os->os_id, 'bank' => 'Banco QA', 'accredited_at' => $date, 'op' => 'REP-'.Str::uuid(), 'gross' => '300.90', 'withheld' => '30.87', 'net' => '270.03'], (string) Str::uuid());
    }

    private function snapshot(array $filters = []): array
    {
        return app(CollectionReportService::class)->snapshot($filters);
    }

    public function test_lot_totals_once_exact_commission_and_historical_context_without_writes(): void
    {
        [, $clinic, $os, $invoices, $bank] = $this->fixture();
        $input = ['clinic_id' => $clinic->cli_id, 'date' => '2026-01-25', 'items' => [['invoice_id' => $invoices[0]->fac_id, 'net_base' => '90.01', 'amount' => '23.13']]];
        $service = app(CommissionService::class);
        $settlement = $service->register($input, $service->preview($input)['version'], (string) Str::uuid(), true);
        $os->update(['os_nombre' => 'Nombre actual', 'os_requiere_recibo' => false]);
        $clinic->update(['cli_nombre' => 'Sede actual', 'cli_porcentaje_comision' => '50']);
        $before = [AuditoriaLog::count(), ReciboCobro::count(), LiquidacionClinica::count(), CobroImputacion::count()];
        $s = $this->snapshot();
        $this->assertSame(['gross' => '30090', 'withheld' => '3087', 'net' => '27003', 'assigned' => '20060', 'unassigned' => '10030', 'commission' => '2313', 'count' => 1], $s['totals']);
        $group = $s['groups']->first();
        $this->assertSame('Cobertura reporte anterior', $group['coverage']);
        $row = $group['rows']->first();
        $this->assertSame('Sede reporte anterior', $row['clinic']);
        $this->assertSame('Paciente reporte anterior 1', $row['patient']);
        $this->assertSame('Pendiente de envío', $row['receipt_state']);
        $commission = $row['commissions']->first();
        $this->assertSame('25.00', $commission['percentage']);
        $this->assertSame('90.01', $commission['base']);
        $this->assertTrue($commission['allocation_match']);
        $this->assertSame($settlement->liq_id, $commission['settlement_id']);
        $this->assertFalse($group['rows'][1]['has_normal']);
        $this->get('/reportes/cobros')->assertOk()->assertSee('Sin comisión normal registrada en esta FC');
        $pdf = $this->get('/reportes/cobros/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertSame($before, [AuditoriaLog::count(), ReciboCobro::count(), LiquidacionClinica::count(), CobroImputacion::count()]);
    }

    public function test_dates_filter_bank_not_invoice_or_commission_and_order_unassigned_banks(): void
    {
        [, , $os, , $bank] = $this->fixture();
        $later = $this->bank($os, '2026-02-01T00:00');
        $s = $this->snapshot();
        $this->assertSame([$later->cob_id, $bank->cob_id], $s['groups']->pluck('id')->all());
        $this->assertCount(0, $s['groups'][0]['rows']);
        $filtered = $this->snapshot(['from' => '2026-01-23', 'to' => '2026-01-23', 'coverage' => (string) $os->os_id]);
        $this->assertSame([$bank->cob_id], $filtered['groups']->pluck('id')->all());
        $this->assertSame(0, $this->snapshot(['from' => '2027-01-01'])['totals']['count']);
        $other = ObraSocial::create(['os_nombre' => 'Otra cobertura', 'os_porcentaje_facturacion' => '100', 'os_requiere_recibo' => false]);
        $this->assertSame(0, $this->snapshot(['coverage' => (string) $other->os_id])['totals']['count']);
    }

    public function test_invalid_filters_never_fall_back_to_all_data_and_can_be_cleared(): void
    {
        $this->fixture();
        foreach ([['from' => 'fecha'], ['to' => '2026-02-30'], ['from' => '2026-02-01', 'to' => '2026-01-01'], ['coverage' => '999999'], ['from' => ['2026-01-01']]] as $filters) {
            try {
                $this->snapshot($filters);
                $this->fail('Debe rechazar filtro inválido');
            } catch (ValidationException) {
                $this->assertSame(2, Factura::count());
            }
        }
        $this->get('/reportes/cobros/pdf?from=invalido')->assertSessionHasErrors('from');
        Livewire::test(CollectionReport::class)->set('from', '2026-02-01')->set('to', '2026-01-01')->assertHasErrors('to')->assertSee('debe ser una fecha igual o posterior')->assertDontSee('validation.after_or_equal')->assertDontSee('Descargar PDF')->assertSee('Revisá los filtros indicados')
            ->call('clearFilters')->assertHasNoErrors()->assertSet('from', '')->assertSee('Descargar PDF');
    }

    public function test_missing_receipt_context_is_not_invented_and_existing_terminal_states_are_shown(): void
    {
        [, , $os, $invoices, $bank] = $this->fixture();
        ReciboCobro::where('rec_fac_id', $invoices[0]->fac_id)->update(['rec_estado' => 'confirmado']);
        ReciboCobro::where('rec_fac_id', $invoices[1]->fac_id)->delete();
        $rows = $this->snapshot()['groups']->first()['rows'];
        $this->assertSame('Confirmado', $rows[0]['receipt_state']);
        $this->assertSame('Sin tarea registrada', $rows[1]['receipt_state']);
        $bank->update(['cob_contexto' => ['requiere_recibo' => false]]);
        $this->assertSame('No requerido según acreditación', $this->snapshot()['groups']->first()['rows'][1]['receipt_state']);
        $bank->update(['cob_contexto' => null]);
        $s = $this->snapshot();
        $this->assertSame('Sin contexto histórico', $s['groups']->first()['coverage']);
        $this->assertSame('Requisito sin contexto histórico', $s['groups']->first()['rows'][1]['receipt_state']);
    }

    public function test_legacy_partial_allocations_do_not_duplicate_commission_total_or_hide_history(): void
    {
        [, $clinic, $os, $invoices, $bank] = $this->fixture();
        $legacy = LiquidacionClinica::create(['liq_cli_id' => $clinic->cli_id, 'liq_fecha_rendicion' => '2026-02-25', 'liq_monto_entregado' => '20', 'liq_ioma_incluido' => '0', 'liq_particulares_incluido' => '0']);
        ComisionDetalle::create(['com_liq_id' => $legacy->liq_id, 'com_fac_id' => $invoices[0]->fac_id, 'com_pac_id' => $invoices[0]->fac_pac_id, 'com_periodo' => '2026-01', 'com_tipo' => 'normal', 'com_monto_esperado' => '20', 'com_monto_pagado' => '20']);
        $other = $this->bank($os, '2026-02-10T14:30');
        CobroImputacion::where('imp_cob_id', $bank->cob_id)->where('imp_fac_id', $invoices[0]->fac_id)->update(['imp_monto_asignado' => '50.15']);
        CobroImputacion::create(['imp_cob_id' => $other->cob_id, 'imp_fac_id' => $invoices[0]->fac_id, 'imp_monto_asignado' => '50.15']);
        $invoices[0]->update(['fac_estado' => 'anulada_nc']);
        $s = $this->snapshot();
        $this->assertSame('2000', $s['totals']['commission']);
        $this->assertSame('20060', $s['totals']['assigned']);
        $this->assertSame('Anulada por NC', $s['groups'][0]['rows'][0]['invoice_state']);
        $this->assertFalse($s['groups'][0]['rows'][0]['commissions'][0]['allocation_match']);
        $this->assertNull($s['groups'][0]['rows'][0]['commissions'][0]['base']);
    }

    public function test_roles_pagination_and_all_result_totals(): void
    {
        [$user, , $os] = $this->fixture();
        for ($i = 0; $i < 6; $i++) {
            $this->bank($os, '2026-02-01T14:30');
        }
        Livewire::test(CollectionReport::class)->assertViewHas('groups', fn ($groups) => $groups->count() === 6 && $groups->total() === 7)
            ->assertViewHas('totals', fn ($totals) => $totals['gross'] === '210630')->call('gotoPage', 2)->assertViewHas('groups', fn ($groups) => $groups->count() === 1);
        $user->update(['usu_rol' => 'profesional']);
        $this->get('/reportes/cobros')->assertOk();
        $this->get('/reportes/cobros/pdf')->assertOk();
        $user->update(['usu_activo' => false]);
        $this->get('/reportes/cobros')->assertRedirect('/ingresar');
        $this->get('/reportes/cobros/pdf')->assertRedirect('/ingresar');
        auth()->logout();
        $this->get('/reportes/cobros')->assertRedirect('/ingresar');
        $this->get('/reportes/cobros/pdf')->assertRedirect('/ingresar');
    }
}
