<?php

namespace Tests\Feature;

use App\Livewire\PortfolioDirectory;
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
use App\Services\PortfolioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PortfolioTest extends TestCase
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

    public function test_scope_ledger_gaps_and_historical_contacts_are_read_only(): void
    {
        $p = $this->fixture();
        $old = $this->invoice($p, '2025-12');
        $later = $this->invoice($p, '2026-01');
        $this->pay($later);
        $credit = $this->invoice($p, '2026-02');
        app(InvoiceService::class)->credit($credit->fac_id, ['point' => '1', 'number' => '99', 'issued_on' => '2026-01-23', 'description' => 'Anulación QA'], (string) Str::uuid());
        foreach (['reemplazada', 'anulada_nc'] as $state) {
            $this->invoice($p, '2026-03')->update(['fac_estado' => $state]);
        }
        $this->invoice($p, '2026-04')->update(['fac_reemplazada_por_id' => $later->fac_id]);
        $this->invoice($p, '2026-05')->update(['fac_importe_bruto' => '0.00']);
        ObraSocial::find($p->pac_os_id)->update(['os_nombre' => 'Nombre nuevo', 'os_portal_url' => 'https://example.test/portal', 'os_email_facturacion' => 'cobros@example.test']);
        $p->update(['pac_nombre_completo' => 'Nombre nuevo paciente', 'pac_estado' => 'baja']);
        $audits = AuditoriaLog::count();
        $notifications = NotificacionSistema::count();
        $snapshot = app(PortfolioService::class)->snapshot([]);
        $this->assertSame([$old->fac_id], $snapshot['rows']->pluck('id')->all());
        $this->assertSame(['count' => 1, 'amount' => '10030', 'paid' => '0', 'balance' => '10030'], $snapshot['totals']);
        $row = $snapshot['rows']->first();
        $this->assertTrue($row['gap']);
        $this->assertSame('Paciente histórico QA', $row['patient']);
        $this->assertSame('Cobertura anterior QA', $row['coverage']);
        $this->assertSame('https://example.test/portal', $row['portal']);
        Livewire::test(PortfolioDirectory::class)->assertSee('Paciente histórico QA')->assertSee('100,30')->assertSee('SALTO — Mes post. cobrado');
        $this->get('/cartera/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($audits, AuditoriaLog::count());
        $this->assertSame($notifications, NotificacionSistema::count());
        $this->pay($old);
        $this->assertSame(0, app(PortfolioService::class)->snapshot([])['totals']['count']);
    }

    public function test_historical_partial_and_unassigned_funds_use_only_actual_ledger(): void
    {
        $p = $this->fixture();
        $f = $this->invoice($p, '2026-01');
        $this->pay($f);
        // Existing historical allocation fixture; new partial allocations remain prohibited.
        CobroImputacion::where('imp_fac_id', $f->fac_id)->update(['imp_monto_asignado' => '10.10']);
        $f->fresh()->update(['fac_estado' => 'emitida']);
        $snapshot = app(PortfolioService::class)->snapshot([]);
        $this->assertSame(['count' => 1, 'amount' => '10030', 'paid' => '1010', 'balance' => '9020'], $snapshot['totals']);
        $this->assertSame('9020', $snapshot['groups']->first()['balance']);
        app(CollectionService::class)->register(['coverage_id' => $f->fac_os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-23T14:30', 'op' => 'Sin asignar', 'gross' => '500', 'withheld' => '0', 'net' => '500', 'notes' => 'QA'], (string) Str::uuid());
        $this->assertSame($snapshot['totals'], app(PortfolioService::class)->snapshot([])['totals']);
    }

    public function test_filters_pagination_and_all_results_exact_totals(): void
    {
        $p = $this->fixture();
        for ($i = 0; $i < 13; $i++) {
            $this->invoice($p, '2026-01', ['unit_value' => '0.10', 'amount' => '0.10']);
        }
        $this->invoice($p, '2026-02', ['unit_value' => '0.20', 'amount' => '0.20']);
        $institutional = $this->invoice($p, '2026-03', ['institutional' => true, 'patient_id' => null]);
        $component = Livewire::test(PortfolioDirectory::class)->assertViewHas('rows', fn ($rows) => $rows->total() === 15 && $rows->count() === 12)->assertViewHas('totals', fn ($totals) => $totals['balance'] === '10180');
        $component->call('gotoPage', 2)->assertViewHas('rows', fn ($rows) => $rows->count() === 3)->set('search', '94000001')->assertViewHas('rows', fn ($rows) => $rows->currentPage() === 1 && $rows->total() === 14)
            ->set('period', '2026-01')->assertViewHas('totals', fn ($totals) => $totals['balance'] === '130')->set('coverage', (string) $p->pac_os_id)->set('patient', (string) $p->pac_id)->assertViewHas('rows', fn ($rows) => $rows->total() === 13)
            ->call('clearFilters')->set('patient', 'institutional')->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        $snapshot = app(PortfolioService::class)->snapshot([]);
        $this->assertCount(2, $snapshot['groups']);
        $this->assertSame('Institucional · Sede alertas QA', $snapshot['rows']->firstWhere('id', $institutional->fac_id)['patient']);
        $this->assertSame('12.345.678.901.234.567,89', PortfolioService::displayCents('1234567890123456789'));
    }

    public function test_invalid_filters_safe_contacts_and_pdf_permissions(): void
    {
        $p = $this->fixture();
        $this->invoice($p, '2026-01');
        ObraSocial::find($p->pac_os_id)->update(['os_portal_url' => 'javascript:alert(1)', 'os_email_facturacion' => 'bad email']);
        $row = app(PortfolioService::class)->snapshot([])['rows']->first();
        $this->assertNull($row['portal']);
        $this->assertNull($row['email']);
        $this->assertStringNotContainsString('<script>', PortfolioService::pdfText('<script>alert(1)</script>'));
        Livewire::test(PortfolioDirectory::class)->set('period', '2026-13')->assertHasErrors('period')->assertDontSee('Descargar PDF')->call('clearFilters')->assertHasNoErrors()->assertSee('Descargar PDF');
        foreach ([['period' => '2026-13'], ['patient' => '1 OR 1'], ['coverage' => '999999'], ['search' => ['bad']]] as $filters) {
            $this->getJson(route('portfolio.pdf', $filters))->assertUnprocessable();
        }
        auth()->user()->update(['usu_rol' => 'profesional']);
        $this->get('/cartera')->assertOk();
        $response = $this->get('/cartera/pdf');
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        auth()->user()->update(['usu_activo' => false]);
        $this->get('/cartera/pdf')->assertRedirect('/ingresar');
    }

    public function test_same_patient_keeps_one_group_across_coverages_and_safe_filter_names(): void
    {
        $p = $this->fixture();
        $first = $this->invoice($p, '2025-12');
        $other = ObraSocial::create(['os_nombre' => 'Segunda cobertura QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $p->update(['pac_os_id' => $other->os_id]);
        $second = $this->invoice($p, '2026-01');
        $snapshot = app(PortfolioService::class)->snapshot(['patient' => (string) $p->pac_id]);
        $this->assertCount(1, $snapshot['groups']);
        $this->assertSame('20060', $snapshot['groups']->first()['balance']);
        $this->assertSame('Cobertura anterior QA', $snapshot['rows']->firstWhere('id', $first->fac_id)['coverage']);
        $this->assertSame('Segunda cobertura QA', $snapshot['rows']->firstWhere('id', $second->fac_id)['coverage']);
        $filtered = app(PortfolioService::class)->snapshot(['coverage' => (string) $other->os_id]);
        $this->assertSame([$second->fac_id], $filtered['rows']->pluck('id')->all());
        $this->assertSame('Segunda cobertura QA', $filtered['filterLabels']['coverage']);
        $this->assertSame('Paciente histórico QA', $snapshot['filterLabels']['patient']);
    }

    public function test_guest_cannot_access_screen_or_pdf(): void
    {
        $this->get('/cartera')->assertRedirect('/ingresar');
        $this->get('/cartera/pdf')->assertRedirect('/ingresar');
    }
}
