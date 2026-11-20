<?php

namespace Tests\Feature;

use App\Livewire\ReceiptDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\CobroBancario;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use App\Services\ReceiptTaskService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptTaskTest extends TestCase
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

    public function test_tasks_are_atomic_unique_and_preserve_accreditation_deadline_across_weekend(): void
    {
        [$p,$os] = $this->fixture();
        $a = $this->invoice($p);
        $b = $this->invoice($p);
        $bank = $this->bank($os);
        $this->assertSame(0, ReciboCobro::count());
        $token = (string) Str::uuid();
        $this->allocate($bank, [$a, $b], $token);
        $tasks = ReciboCobro::orderBy('rec_fac_id')->get();
        $this->assertCount(2, $tasks);
        foreach ($tasks as $task) {
            $this->assertSame('sin_solicitud', $task->rec_estado);
            $this->assertSame('2026-01-25 17:30:00', $task->rec_fecha_limite->format('Y-m-d H:i:s'));
            $this->assertNull($task->rec_fecha_solicitud);
            $this->assertNull($task->rec_fecha_envio);
        }
        $audits = AuditoriaLog::count();
        $this->allocate($bank, [$b, $a], $token);
        $this->assertSame(2, ReciboCobro::count());
        $this->assertSame($audits, AuditoriaLog::count());
        $this->assertSame(2, AuditoriaLog::where('aud_accion', 'tarea_recibo_creada')->count());
        $os->update(['os_nombre' => 'Catálogo actual cambiado', 'os_plazo_recibo_horas' => 1, 'os_requiere_recibo' => false]);
        app(ReceiptTaskService::class)->forAllocation(CobroImputacion::where('imp_fac_id', $a->fac_id)->firstOrFail());
        $this->assertSame('2026-01-25 17:30:00', $tasks[0]->fresh()->rec_fecha_limite->format('Y-m-d H:i:s'));
        Livewire::test(ReceiptDirectory::class)->assertSee('Cobertura recibos QA')->assertDontSee('Catálogo actual cambiado')->call('show', $tasks[0]->rec_id)->assertSee('Tarea Recibo Creada')->assertSee('Plazo en horas corridas');
    }

    public function test_snapshot_false_or_unknown_does_not_invent_requirement_from_current_catalog(): void
    {
        [$p,$os] = $this->fixture();
        foreach ([false, null] as $required) {
            $f = $this->invoice($p);
            $bank = $this->bank($os);
            $context = $bank->cob_contexto;
            $context['requiere_recibo'] = $required;
            $bank->update(['cob_contexto' => $context]);
            $this->allocate($bank, [$f]);
        }
        $this->assertSame(0, ReciboCobro::count());
    }

    public function test_missing_deadline_or_hour_creates_review_task_without_using_catalog(): void
    {
        [$p,$os] = $this->fixture();
        foreach (['hours', 'time'] as $missing) {
            $f = $this->invoice($p);
            $bank = $this->bank($os);
            if ($missing === 'hours') {
                $context = $bank->cob_contexto;
                $context['plazo_recibo_horas'] = null;
                $bank->update(['cob_contexto' => $context]);
            } else {
                $bank->update(['cob_acreditado_at' => null]);
            }$this->allocate($bank, [$f]);
        }
        $this->assertSame(2, ReciboCobro::whereNull('rec_fecha_limite')->count());
        Livewire::test(ReceiptDirectory::class)->set('term', 'incomplete')->assertViewHas('rows', fn ($r) => $r->total() === 2)->assertSee('Plazo por revisar');
    }

    public function test_failure_to_audit_task_rolls_back_entire_payment_and_task(): void
    {
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p);
        $bank = $this->bank($os);
        $count = AuditoriaLog::count();
        $this->mock(AuditService::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('Fallo QA de auditoría'));
        try {
            $this->allocate($bank, [$f]);
            $this->fail('Debe revertir');
        } catch (\RuntimeException $e) {
            $this->assertSame('Fallo QA de auditoría', $e->getMessage());
        }
        $this->assertSame(0, ReciboCobro::count());
        $this->assertSame(0, CobroImputacion::count());
        $this->assertSame('emitida', $f->fresh()->fac_estado);
        $this->assertSame($count, AuditoriaLog::count());
    }

    public function test_insufficient_batch_does_not_create_tasks_or_partial_payments(): void
    {
        [$p,$os] = $this->fixture();
        $a = $this->invoice($p);
        $b = $this->invoice($p);
        $bank = $this->bank($os, ['gross' => '100.30', 'net' => '100.30', 'withheld' => '0']);
        try {
            $this->allocate($bank, [$a, $b]);
            $this->fail('Debe rechazar');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('record', $e->errors());
        }
        $this->assertSame(0, ReciboCobro::count());
        $this->assertSame(0, CobroImputacion::count());
    }

    public function test_unique_pair_is_enforced_in_database(): void
    {
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p);
        $bank = $this->bank($os);
        $this->allocate($bank, [$f]);
        $task = ReciboCobro::firstOrFail();
        try {
            DB::transaction(fn () => ReciboCobro::create(['rec_fac_id' => $task->rec_fac_id, 'rec_cob_id' => $task->rec_cob_id, 'rec_estado' => 'sin_solicitud']));
            $this->fail('Debe impedir duplicado');
        } catch (QueryException $e) {
            $this->assertTrue(true);
        }
        $this->assertSame(1, ReciboCobro::count());
    }

    public function test_filters_detail_navigation_and_professional_read_only(): void
    {
        [$p,$os,$user] = $this->fixture();
        $f = $this->invoice($p);
        $bank = $this->bank($os);
        $this->allocate($bank, [$f]);
        $task = ReciboCobro::firstOrFail();
        $audits = AuditoriaLog::count();
        Livewire::test(ReceiptDirectory::class)->set('search', 'RECIBOS-QA')->set('term', 'elapsed')->assertViewHas('rows', fn ($r) => $r->total() === 1)->set('status', 'enviado')->assertSee('No encontramos coincidencias')->call('clearFilters')->assertViewHas('rows', fn ($r) => $r->total() === 1)->call('show', $task->rec_id)->assertSee(route('invoices', ['comprobante' => $f->fac_id]), false)->assertSee(route('collections', ['acreditacion' => $bank->cob_id]), false);
        $user->update(['usu_rol' => 'profesional']);
        $this->get('/recibos')->assertOk();
        $this->get(route('collections', ['acreditacion' => $bank->cob_id]))->assertOk()->assertSee('Imputaciones conservadas');
        Livewire::test(ReceiptDirectory::class)->call('show', $task->rec_id)->assertSee('Paciente recibos QA');
        $this->assertSame($audits, AuditoriaLog::count());
        try {
            app(ReceiptTaskService::class)->forAllocation(CobroImputacion::firstOrFail());
            $this->fail('Debe negar creación');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }
        $user->update(['usu_activo' => false]);
        Livewire::test(ReceiptDirectory::class)->assertForbidden();
    }

    public function test_new_institutional_payment_can_create_receipt_without_fake_patient(): void
    {
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p, ['institutional' => true, 'patient_id' => null, 'sessions' => '0']);
        $bank = $this->bank($os);
        $this->allocate($bank, [$f]);
        $this->assertSame(1, ReciboCobro::count());
        Livewire::test(ReceiptDirectory::class)->assertSee('Institucional');
    }

    public function test_read_does_not_backfill_prior_payments(): void
    {
        [$p,$os] = $this->fixture();
        $os->update(['os_requiere_recibo' => false]);
        $f = $this->invoice($p);
        $bank = $this->bank($os);
        $this->allocate($bank, [$f]);
        $context = $bank->cob_contexto;
        $context['requiere_recibo'] = true;
        $bank->update(['cob_contexto' => $context]);
        Livewire::test(ReceiptDirectory::class)->assertSee('Sin tareas de recibo');
        $this->assertSame(0, ReciboCobro::count());
    }

    public function test_deadline_filter_boundary_and_locked_identity(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 18:00:00', 'UTC'));
        [$p, $os] = $this->fixture();
        $f = $this->invoice($p);
        $bank = $this->bank($os, ['accredited_at' => '2026-11-20T14:00']);
        $this->allocate($bank, [$f]);
        $task = ReciboCobro::firstOrFail();
        Livewire::test(ReceiptDirectory::class)->set('term', 'within_term')->assertViewHas('rows', fn ($r) => $r->total() === 1)->assertSee('Dentro de plazo');
        $this->travelTo($task->rec_fecha_limite);
        Livewire::test(ReceiptDirectory::class)->set('term', 'within_term')->assertViewHas('rows', fn ($r) => $r->total() === 1);
        $this->travel(1)->seconds();
        Livewire::test(ReceiptDirectory::class)->set('term', 'elapsed')->assertViewHas('rows', fn ($r) => $r->total() === 1);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(ReceiptDirectory::class)->set('selected', $task->rec_id);
    }

    public function test_guest_cannot_read_receipts(): void
    {
        $this->get('/recibos')->assertRedirect('/ingresar');
    }
}
