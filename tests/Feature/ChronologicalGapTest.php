<?php

namespace Tests\Feature;

use App\Livewire\CollectionAlerts;
use App\Livewire\InvoiceDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\NotificacionSistema;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use App\Services\SaltoCronologicoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ChronologicalGapTest extends TestCase
{
    use RefreshDatabase;

    private int $number = 0;

    private function fixture(): Paciente
    {
        $this->actingAs(Usuario::create(['usu_nombre' => 'Alertas QA', 'usu_email' => 'alertas@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]));
        $os = ObraSocial::create(['os_nombre' => 'Cobertura anterior QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $clinic = Clinica::create(['cli_nombre' => 'Sede alertas QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);

        return Paciente::create(['pac_codigo' => 'SALTO-QA', 'pac_nombre_completo' => 'Paciente histórico QA', 'pac_dni' => '94000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);
    }

    private function invoice(Paciente $p, string $period, array $extra = []): Factura
    {
        return app(InvoiceService::class)->register(array_replace(['institutional' => false, 'patient_id' => $p->pac_id, 'clinic_id' => $p->pac_cli_id, 'coverage_id' => $p->pac_os_id, 'point' => '1', 'number' => (string) ++$this->number, 'issued_on' => '2026-01-20', 'period' => $period, 'sessions' => '1', 'unit_value' => '100.30', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Prestaciones ficticias de alertas'], $extra), (string) Str::uuid());
    }

    private function pay(Factura $f): void
    {
        $service = app(CollectionService::class);
        $bank = $service->register(['coverage_id' => $f->fac_os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-22T14:30', 'op' => 'QA-'.$f->fac_id, 'gross' => $f->fac_importe_bruto, 'withheld' => '0', 'net' => $f->fac_importe_bruto, 'notes' => 'Prueba ficticia'], (string) Str::uuid());
        $service->allocate($bank->cob_id, [['invoice_id' => $f->fac_id]], (string) Str::uuid());
    }

    private function ids(): array
    {
        return app(SaltoCronologicoService::class)->query()->orderBy('fac_id')->pluck('fac_id')->all();
    }

    public function test_detects_across_year_and_coverage_preserving_snapshot_and_without_writes(): void
    {
        $p = $this->fixture();
        $old = $this->invoice($p, '2025-12');
        $os = ObraSocial::create(['os_nombre' => 'Cobertura nueva QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $p->update(['pac_os_id' => $os->os_id, 'pac_nombre_completo' => 'Nombre actual QA']);
        $later = $this->invoice($p, '2026-01');
        $this->pay($later);
        $last = $this->invoice($p, '2026-02');
        $this->pay($last);
        $audits = AuditoriaLog::count();
        $notifications = NotificacionSistema::count();
        $this->assertSame([$old->fac_id], $this->ids());
        $this->assertSame($last->fac_id, (int) app(SaltoCronologicoService::class)->query()->first()->fac_alerta_posterior_id);
        Livewire::test(CollectionAlerts::class)->assertSee('Paciente histórico QA')->assertSee('Cobertura anterior QA')->assertSee('Cobertura nueva QA')->assertSee('100,30')->assertSee(route('invoices', ['comprobante' => $old->fac_id]), false)->assertSee(route('invoices', ['comprobante' => $last->fac_id]), false);
        Livewire::test(InvoiceDirectory::class)->assertSee('SALTO — Mes post. cobrado');
        $this->get('/inicio')->assertOk()->assertSee('1 comprobante con salto de cobro');
        $this->assertSame($audits, AuditoriaLog::count());
        $this->assertSame($notifications, NotificacionSistema::count());
    }

    public function test_approval_state_only_payment_same_month_and_other_patient_do_not_trigger(): void
    {
        $p = $this->fixture();
        $old = $this->invoice($p, '2026-01');
        $approved = $this->invoice($p, '2026-02');
        $approved->update(['fac_estado' => 'aprobada']);
        $stateOnly = $this->invoice($p, '2026-03');
        $stateOnly->update(['fac_estado' => 'cobrada']);
        $same = $this->invoice($p, '2026-01');
        $this->pay($same);
        $other = $p->replicate();
        $other->pac_codigo = 'OTRO-QA';
        $other->pac_dni = '94000002';
        $other->save();
        $otherPaid = $this->invoice($other, '2026-04');
        $this->pay($otherPaid);
        $this->assertSame([], $this->ids());
        Livewire::test(CollectionAlerts::class)->assertSee('Sin saltos de cobro detectados');
        $this->assertSame('emitida', $old->fresh()->fac_estado);
    }

    public function test_paid_pending_and_total_credit_remove_alerts_without_deleting_history(): void
    {
        $p = $this->fixture();
        $old = $this->invoice($p, '2026-01');
        $second = $this->invoice($p, '2026-02');
        $later = $this->invoice($p, '2026-03');
        $this->pay($later);
        $this->assertSame([$old->fac_id, $second->fac_id], $this->ids());
        $this->pay($old);
        $this->assertSame([$second->fac_id], $this->ids());
        app(InvoiceService::class)->credit($second->fac_id, ['point' => '1', 'number' => '99', 'issued_on' => '2026-01-23', 'description' => 'Anulación ficticia'], (string) Str::uuid());
        $this->assertSame([], $this->ids());
        $this->assertSame(4, Factura::count());
    }

    public function test_invalid_periods_institutional_annulled_and_replaced_are_excluded(): void
    {
        $p = $this->fixture();
        $old = $this->invoice($p, '2025-01');
        $later = $this->invoice($p, '2026-02');
        $this->pay($later);
        foreach (['2025-0a', '2025-00', '2025-13', '20a5-01', '2025-1', '2025-01x'] as $period) {
            $old->update(['fac_periodo' => $period]);
            $this->assertSame([], $this->ids());
        }
        $old->update(['fac_periodo' => '2025-01']);
        foreach (['2026-0a', '2026-00', '2026-13', '20a6-02', '2026-2'] as $period) {
            $later->update(['fac_periodo' => $period]);
            $this->assertSame([], $this->ids());
        }
        $later->update(['fac_periodo' => '2026-02']);
        foreach (['anulada_nc', 'reemplazada'] as $state) {
            $old->update(['fac_estado' => $state]);
            $this->assertSame([], $this->ids());
        }
        $old->update(['fac_estado' => 'emitida', 'fac_reemplazada_por_id' => $later->fac_id]);
        $this->assertSame([], $this->ids());
        $old->update(['fac_reemplazada_por_id' => null, 'fac_es_institucional' => true]);
        $this->assertSame([], $this->ids());
        $old->update(['fac_es_institucional' => false]);
        $later->update(['fac_reemplazada_por_id' => $old->fac_id]);
        $this->assertSame([], $this->ids());
        $later->update(['fac_reemplazada_por_id' => null]);
        $this->assertSame([$old->fac_id], $this->ids());
    }

    public function test_filters_pagination_and_professional_access(): void
    {
        $p = $this->fixture();
        for ($i = 0; $i < 13; $i++) {
            $this->invoice($p, '2025-12');
        }
        $later = $this->invoice($p, '2026-01');
        $this->pay($later);
        $component = Livewire::test(CollectionAlerts::class)->assertViewHas('rows', fn ($rows) => $rows->total() === 13 && $rows->count() === 12);
        $component->call('gotoPage', 2)->assertViewHas('rows', fn ($rows) => $rows->count() === 1)->set('search', '94000001')->assertViewHas('rows', fn ($rows) => $rows->currentPage() === 1 && $rows->total() === 13)->set('period', '2026-01')->assertSee('No encontramos coincidencias')->call('clearFilters')->assertViewHas('rows', fn ($rows) => $rows->total() === 13);
        auth()->user()->update(['usu_rol' => 'profesional']);
        $this->get('/alertas')->assertOk();
        Livewire::test(CollectionAlerts::class)->assertSee('SALTO — Mes post. cobrado')->assertDontSee('Registrar factura');
        auth()->user()->update(['usu_activo' => false]);
        Livewire::test(CollectionAlerts::class)->assertForbidden();
    }

    public function test_incomplete_or_excess_ledger_is_not_a_complete_later_payment(): void
    {
        $p = $this->fixture();
        $old = $this->invoice($p, '2026-01');
        $later = $this->invoice($p, '2026-02');
        $this->pay($later);
        $imp = CobroImputacion::where('imp_fac_id', $later->fac_id)->firstOrFail();
        foreach (['50.00', '100.31'] as $amount) {
            $imp->update(['imp_monto_asignado' => $amount]);
            $this->assertSame([], $this->ids());
        }
        $imp->update(['imp_monto_asignado' => '100.30']);
        $this->assertSame([$old->fac_id], $this->ids());
    }

    public function test_guest_cannot_access_alerts(): void
    {
        $this->get('/alertas')->assertRedirect('/ingresar');
    }
}
