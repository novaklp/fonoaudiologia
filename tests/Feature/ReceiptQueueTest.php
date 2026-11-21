<?php

namespace Tests\Feature;

use App\Livewire\ReceiptDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\CobroBancario;
use App\Models\Factura;
use App\Models\NotificacionSistema;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use App\Services\ReceiptQueueService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptQueueTest extends TestCase
{
    use RefreshDatabase;

    private int $number = 0;

    private function fixture(): array
    {
        $user = Usuario::create(['usu_nombre' => 'Recibos QA', 'usu_email' => 'recibos@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $os = ObraSocial::create(['os_nombre' => 'Cobertura recibos QA', 'os_requiere_recibo' => true, 'os_plazo_recibo_horas' => 48, 'os_porcentaje_facturacion' => '100']);
        $clinic = Clinica::create(['cli_nombre' => 'Sede recibos QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $p = Paciente::create(['pac_codigo' => 'REC-QA', 'pac_nombre_completo' => 'Paciente recibos QA', 'pac_dni' => '95000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);

        return [$p, $os, $user];
    }

    private function invoice(Paciente $p, array $extra = []): Factura
    {
        return app(InvoiceService::class)->register(array_replace(['institutional' => false, 'patient_id' => $p->pac_id, 'clinic_id' => $p->pac_cli_id, 'coverage_id' => $p->pac_os_id, 'point' => '1', 'number' => (string) ++$this->number, 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '100.30', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Prestaciones ficticias de recibos'], $extra), (string) Str::uuid());
    }

    private function bank(ObraSocial $os, array $extra = []): CobroBancario
    {
        return app(CollectionService::class)->register(array_replace(['coverage_id' => $os->os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-23T14:30', 'op' => 'RECIBOS-QA', 'gross' => '200.60', 'withheld' => '20.60', 'net' => '180', 'notes' => 'Constancia ficticia'], $extra), (string) Str::uuid());
    }

    private function allocate(CobroBancario $bank, array $invoices, ?string $token = null): void
    {
        app(CollectionService::class)->allocate($bank->cob_id, array_map(fn ($f) => ['invoice_id' => $f->fac_id], $invoices), $token ?? (string) Str::uuid());
    }

    private function task(Paciente $p, ObraSocial $os, string $state, ?string $deadline): ReciboCobro
    {
        $f = $this->invoice($p);
        $b = $this->bank($os);
        $this->allocate($b, [$f]);
        $task = ReciboCobro::where('rec_fac_id', $f->fac_id)->firstOrFail();
        // Fixtures for preserved states; this change does not implement receipt delivery.
        $task->update(['rec_estado' => $state, 'rec_fecha_limite' => $deadline]);

        return $task;
    }

    public function test_pending_summary_matches_filters_excludes_delivered_and_does_not_write(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 18:00:00', 'UTC'));
        [$p,$os] = $this->fixture();
        $a = $this->task($p, $os, 'sin_solicitud', '2026-11-20 17:59:59');
        $b = $this->task($p, $os, 'solicitado', '2026-11-19 17:00:00');
        $this->task($p, $os, 'sin_solicitud', '2026-11-20 18:00:00');
        $this->task($p, $os, 'solicitado', '2026-11-21 18:00:00');
        $unknown = $this->task($p, $os, 'sin_solicitud', null);
        $this->task($p, $os, 'enviado', '2026-11-19 18:00:00');
        $this->task($p, $os, 'confirmado', null);
        $audits = AuditoriaLog::count();
        $notifications = NotificacionSistema::count();
        $queue = app(ReceiptQueueService::class);
        $this->assertSame(['pending' => 5, 'elapsed' => 2, 'incomplete' => 1, 'within_term' => 2], $queue->summary());
        $this->assertSame([$a->rec_id, $b->rec_id], $queue->query('elapsed')->orderBy('rec_id')->pluck('rec_id')->all());
        $this->assertSame([$unknown->rec_id], $queue->query('incomplete')->pluck('rec_id')->all());
        $this->assertSame(2, $queue->query('within_term')->count());
        $this->get('/inicio')->assertOk()->assertSee('Pendientes de recibos')->assertSee('Plazo transcurrido: 2 recibos')->assertSee(route('receipts', ['plazo' => 'incomplete']), false);
        Livewire::test(ReceiptDirectory::class)->set('term', 'elapsed')->assertViewHas('rows', fn ($r) => $r->total() === 2);
        $this->assertSame($audits, AuditoriaLog::count());
        $this->assertSame($notifications, NotificacionSistema::count());
    }

    public function test_second_precision_boundary_and_weekend_use_same_clock_in_query_and_label(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-23 18:00:00', 'UTC'));
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p);
        $b = $this->bank($os);
        $this->allocate($b, [$f]);
        $task = ReciboCobro::firstOrFail();
        $this->assertSame('2026-01-25 17:30:00', $task->rec_fecha_limite->format('Y-m-d H:i:s'));
        $queue = app(ReceiptQueueService::class);
        $boundary = CarbonImmutable::parse('2026-01-25 14:30:00', 'America/Argentina/Buenos_Aires');
        $this->travelTo($boundary->addMicroseconds(500000));
        $this->assertSame('within_term', $queue->classify($task, $queue->instant()));
        $this->assertSame(1, $queue->summary()['within_term']);
        Livewire::test(ReceiptDirectory::class)->set('term', 'within_term')->assertViewHas('rows', fn ($r) => $r->total() === 1)->assertSee('Dentro de plazo');
        $this->travelTo($boundary->addSecond());
        $this->assertSame('elapsed', $queue->classify($task, $queue->instant()));
        $this->assertSame(1, $queue->summary()['elapsed']);
        Livewire::test(ReceiptDirectory::class)->set('term', 'elapsed')->assertViewHas('rows', fn ($r) => $r->total() === 1)->assertSee('Plazo transcurrido');
    }

    public function test_current_catalog_never_fills_missing_deadline_or_rewrites_existing_tasks(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 18:00:00', 'UTC'));
        [$p,$os] = $this->fixture();
        $known = $this->task($p, $os, 'sin_solicitud', '2026-11-19 18:00:00');
        $unknown = $this->task($p, $os, 'solicitado', null);
        $os->update(['os_nombre' => 'Actual cambiado', 'os_requiere_recibo' => false, 'os_plazo_recibo_horas' => 1]);
        $this->assertSame(['pending' => 2, 'elapsed' => 1, 'incomplete' => 1, 'within_term' => 0], app(ReceiptQueueService::class)->summary());
        $this->assertNull($unknown->fresh()->rec_fecha_limite);
        Livewire::test(ReceiptDirectory::class)->set('term', 'incomplete')->assertSee('Cobertura recibos QA')->assertDontSee('Actual cambiado');
        $known->update(['rec_estado' => 'enviado']);
        $this->assertSame(['pending' => 1, 'elapsed' => 0, 'incomplete' => 1, 'within_term' => 0], app(ReceiptQueueService::class)->summary());
    }

    public function test_url_filters_are_preserved_validated_and_can_be_cleared(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 18:00:00', 'UTC'));
        [$p,$os] = $this->fixture();
        $a = $this->task($p, $os, 'sin_solicitud', '2026-11-19 18:00:00');
        $this->task($p, $os, 'solicitado', null);
        Livewire::withQueryParams(['plazo' => 'elapsed', 'estado' => 'sin_solicitud', 'cobro' => (string) $a->rec_cob_id])->test(ReceiptDirectory::class)->assertSet('term', 'elapsed')->assertSee('Limpiar filtros')->assertSet('status', 'sin_solicitud')->assertSet('collection', (string) $a->rec_cob_id)->assertViewHas('rows', fn ($r) => $r->total() === 1)->call('clearFilters')->assertSet('term', '')->assertSet('status', '')->assertSet('collection', '')->assertViewHas('rows', fn ($r) => $r->total() === 2);
        foreach (['term' => 'invalid', 'status' => 'fake', 'collection' => '-1', 'search' => str_repeat('x', 151)] as $field => $bad) {
            Livewire::test(ReceiptDirectory::class)->set($field, $bad)->assertHasErrors($field)->assertViewHas('rows', fn ($r) => $r->total() === 0)->call('clearFilters')->assertHasNoErrors()->assertViewHas('rows', fn ($r) => $r->total() === 2);
        }
    }

    public function test_empty_queue_and_professional_permissions(): void
    {
        [$p,$os,$user] = $this->fixture();
        $this->assertSame(['pending' => 0, 'elapsed' => 0, 'incomplete' => 0, 'within_term' => 0], app(ReceiptQueueService::class)->summary());
        $user->update(['usu_rol' => 'profesional']);
        $this->get('/inicio')->assertOk()->assertSee('Plazo transcurrido: 0 recibos');
        Livewire::withQueryParams(['plazo' => 'elapsed'])->test(ReceiptDirectory::class)->assertSee('No encontramos coincidencias');
        $user->update(['usu_activo' => false]);
        $this->expectException(AuthorizationException::class);
        app(ReceiptQueueService::class)->summary();
    }
}
