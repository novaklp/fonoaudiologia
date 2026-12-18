<?php

namespace Tests\Feature;

use App\Livewire\ReceiptDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\ReciboEvento;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use App\Services\ReceiptQueueService;
use App\Services\ReceiptTrackingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $admin = Usuario::create(['usu_nombre' => 'Entrega recibo QA', 'usu_email' => 'seguimiento@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($admin);
        $coverage = ObraSocial::create(['os_nombre' => 'Cobertura seguimiento QA', 'os_requiere_recibo' => true, 'os_plazo_recibo_horas' => 48, 'os_porcentaje_facturacion' => '100', 'os_recibo_canal' => 'email', 'os_recibo_destino' => 'recibos@example.test']);
        $clinic = Clinica::create(['cli_nombre' => 'Sede seguimiento QA', 'cli_porcentaje_comision' => '0', 'cli_es_propio' => true]);
        $patient = Paciente::create(['pac_codigo' => 'SEG-QA', 'pac_nombre_completo' => 'Paciente seguimiento QA', 'pac_dni' => '98000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $coverage->os_id, 'pac_estado' => 'activo']);
        $invoice = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $patient->pac_id, 'clinic_id' => $clinic->cli_id, 'coverage_id' => $coverage->os_id, 'point' => '1', 'number' => '26', 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '100.30', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Prestaciones ficticias de seguimiento'], (string) Str::uuid());
        $bank = app(CollectionService::class)->register(['coverage_id' => $coverage->os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-23T14:30', 'op' => 'SEG-QA', 'gross' => '100.30', 'withheld' => '10.30', 'net' => '90'], (string) Str::uuid());
        app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $invoice->fac_id]], (string) Str::uuid());

        return [ReciboCobro::firstOrFail(), $admin, $coverage];
    }

    private function input(array $extra = []): array
    {
        return array_replace(['state' => 'enviado', 'date' => '2026-01-24T10:30', 'channel' => 'email', 'destination' => 'recibos@example.test', 'notes' => 'Entrega externa ficticia'], $extra);
    }

    private function record(ReciboCobro $receipt, array $extra = [], ?string $token = null): ReciboEvento
    {
        return app(ReceiptTrackingService::class)->record($receipt->rec_id, $this->input($extra), ReceiptTrackingService::version($receipt->fresh()), $token ?? (string) Str::uuid());
    }

    private function rejected(callable $action, string $field): void
    {
        $before = [ReciboEvento::count(), AuditoriaLog::count()];
        try {
            $action();
            $this->fail('Debió rechazar '.$field);
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());
        }
        $this->assertSame($before, [ReciboEvento::count(), AuditoriaLog::count()]);
    }

    public function test_direct_send_optional_attachment_and_confirmation_preserve_accounting_and_leave_queue(): void
    {
        [$receipt] = $this->fixture();
        $before = [$receipt->fac->getAttributes(), $receipt->cob->getAttributes(), $receipt->rec_fecha_limite->format('c')];
        $this->assertSame(1, app(ReceiptQueueService::class)->summary()['pending']);
        $sent = $this->record($receipt);
        $this->assertSame('13:30', $sent->rce_fecha->format('H:i'));
        $this->assertSame('enviado', $receipt->fresh()->rec_estado);
        $this->assertNull($receipt->fresh()->rec_fecha_solicitud);
        $this->assertSame(0, $receipt->media()->count());
        $this->assertSame(0, app(ReceiptQueueService::class)->summary()['pending']);
        $this->record($receipt, ['state' => 'confirmado', 'date' => '2026-01-25T12:00', 'channel' => 'portal', 'destination' => 'https://example.test/portal', 'notes' => 'Recepción verificada']);
        $this->assertSame('confirmado', $receipt->fresh()->rec_estado);
        $this->assertSame('2026-01-24 13:30:00', $receipt->fresh()->rec_fecha_envio->format('Y-m-d H:i:s'));
        $this->assertSame(2, $receipt->eventos()->count());
        $this->assertSame(2, AuditoriaLog::where('aud_accion', 'seguimiento_recibo')->count());
        $this->assertSame($before, [$receipt->fac->fresh()->getAttributes(), $receipt->cob->fresh()->getAttributes(), $receipt->fresh()->rec_fecha_limite->format('c')]);
        Livewire::test(ReceiptDirectory::class)->call('show', $receipt->rec_id)->assertSee('Recepción verificada')->assertSee('Entrega externa ficticia')->assertDontSee('Registrar entrega / confirmación');
    }

    public function test_identical_retry_is_idempotent_and_changed_or_other_actor_token_is_rejected(): void
    {
        [$receipt] = $this->fixture();
        $token = (string) Str::uuid();
        $version = ReceiptTrackingService::version($receipt);
        $event = $this->record($receipt, [], $token);
        $audits = AuditoriaLog::count();
        $retry = app(ReceiptTrackingService::class)->record($receipt->rec_id, $this->input(), $version, $token);
        $this->assertSame($event->rce_id, $retry->rce_id);
        $this->assertSame($audits, AuditoriaLog::count());
        $this->rejected(fn () => $this->record($receipt, ['notes' => 'Otro texto'], $token), 'record');
        $this->actingAs(Usuario::create(['usu_nombre' => 'Otro admin QA', 'usu_email' => 'otro-seguimiento@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]));
        $this->rejected(fn () => $this->record($receipt, [], $token), 'record');
        $this->assertSame(1, ReciboEvento::count());
    }

    public function test_invalid_dates_destinations_states_and_missing_send_are_rejected_without_writes(): void
    {
        [$receipt] = $this->fixture();
        foreach ([['date' => '2099-01-01T12:00'], ['date' => '2026-02-30T12:00'], ['date' => '2026-01-23T14:29']] as $extra) {
            $this->rejected(fn () => $this->record($receipt, $extra), 'date');
        }
        foreach ([['channel' => 'portal'], ['destination' => 'no es correo'], ['channel' => 'portal', 'destination' => 'javascript:alert(1)']] as $extra) {
            $this->rejected(fn () => $this->record($receipt, $extra), 'destination');
        }
        foreach (['confirmado', 'sin_solicitud', 'solicitado'] as $state) {
            $this->rejected(fn () => $this->record($receipt, ['state' => $state]), 'state');
        }
        $this->assertSame('sin_solicitud', $receipt->fresh()->rec_estado);
    }

    public function test_stale_form_chronology_and_confirmed_receipt_cannot_overwrite_history(): void
    {
        [$receipt] = $this->fixture();
        $stale = ReceiptTrackingService::version($receipt);
        $this->record($receipt);
        $this->rejected(fn () => app(ReceiptTrackingService::class)->record($receipt->rec_id, $this->input(['state' => 'confirmado']), $stale, (string) Str::uuid()), 'record');
        $this->rejected(fn () => $this->record($receipt, ['date' => '2026-01-24T10:29']), 'date');
        $this->record($receipt, ['date' => '2026-01-24T11:00', 'notes' => 'Segundo envío real']);
        $this->record($receipt, ['state' => 'confirmado', 'date' => '2026-01-24T12:00']);
        $this->rejected(fn () => $this->record($receipt, ['date' => '2026-01-25T12:00']), 'state');
        $this->assertSame(3, $receipt->eventos()->count());
    }

    public function test_audit_failure_rolls_back_domain_event_summary_and_queue(): void
    {
        [$receipt] = $this->fixture();
        $before = $receipt->getAttributes();
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo QA auditoría'));
        try {
            $this->record($receipt);
            $this->fail('Debe revertir');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo QA auditoría', $error->getMessage());
        }
        $this->assertSame($before, $receipt->fresh()->getAttributes());
        $this->assertSame(0, ReciboEvento::count());
        $this->assertSame(1, app(ReceiptQueueService::class)->summary()['pending']);
    }

    public function test_professional_cannot_track_and_selected_resource_is_locked(): void
    {
        [$receipt, $admin] = $this->fixture();
        try {
            Livewire::test(ReceiptDirectory::class)->call('show', $receipt->rec_id)->set('selected', 999);
            $this->fail('Identificador debe estar bloqueado');
        } catch (CannotUpdateLockedPropertyException) {
            $this->assertSame(0, ReciboEvento::count());
        }
        $admin->update(['usu_rol' => 'profesional']);
        Livewire::test(ReceiptDirectory::class)->call('show', $receipt->rec_id)->assertDontSee('Registrar entrega / confirmación')->call('track')->assertForbidden();
        Livewire::test(ReceiptDirectory::class)->call('saveTracking')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        $this->record($receipt);
    }

    public function test_livewire_errors_then_send_and_refresh_history_and_filters(): void
    {
        [$receipt, , $coverage] = $this->fixture();
        $coverage->update(['os_recibo_canal' => 'portal', 'os_recibo_destino' => 'https://example.test/actual']);
        $component = Livewire::test(ReceiptDirectory::class)->call('show', $receipt->rec_id)->call('track')
            ->assertSet('tracking.channel', 'email')->assertSet('tracking.destination', 'recibos@example.test')
            ->call('saveTracking')->assertHasErrors('tracking.date')->set('tracking.date', '2026-01-24T10:30')
            ->call('saveTracking')->assertHasNoErrors()->assertSee('Envíos y confirmaciones');
        $component->set('term', 'elapsed')->assertViewHas('rows', fn ($rows) => $rows->total() === 0)->call('clearFilters')
            ->set('status', 'enviado')->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        Livewire::test(ReceiptDirectory::class)->call('show', $receipt->rec_id)->call('track')->assertSet('tracking.state', 'confirmado')->assertSet('tracking.date', '');
    }

    public function test_database_rejects_changes_to_receipt_event_history(): void
    {
        [$receipt] = $this->fixture();
        $event = $this->record($receipt);
        foreach (['update', 'delete'] as $operation) {
            try {
                DB::transaction(function () use ($event, $operation) {
                    $query = DB::table('recibos_eventos')->where('rce_id', $event->rce_id);
                    $operation === 'update' ? $query->update(['rce_destino' => 'alterado@example.test']) : $query->delete();
                });
                $this->fail('Historial debe ser inmutable');
            } catch (QueryException) {
                $this->assertSame('recibos@example.test', $event->fresh()->rce_destino);
            }
        }
    }

    public function test_operation_token_cannot_be_reused_on_another_receipt_and_invalid_ledger_is_blocked(): void
    {
        [$receipt] = $this->fixture();
        $token = (string) Str::uuid();
        $this->record($receipt, [], $token);
        $otherInvoice = $receipt->fac->replicate();
        $otherInvoice->fill(['fac_numero' => '00000027', 'fac_carga_id' => (string) Str::uuid()])->save();
        $otherReceipt = ReciboCobro::create(['rec_fac_id' => $otherInvoice->fac_id, 'rec_cob_id' => $receipt->rec_cob_id, 'rec_estado' => 'sin_solicitud']);
        $this->rejected(fn () => $this->record($otherReceipt, [], $token), 'record');
        $this->rejected(fn () => $this->record($otherReceipt), 'record');
        $this->assertSame('sin_solicitud', $otherReceipt->fresh()->rec_estado);
    }

    public function test_confirmed_receipt_can_be_reopened_preserving_immutable_history_and_guards(): void
    {
        [$receipt, $admin] = $this->fixture();
        $this->record($receipt);
        $this->record($receipt, ['state' => 'confirmado', 'date' => '2026-01-25T12:00', 'notes' => 'Confirmación equivocada']);

        // Cannot reopen with short reason or unchecked confirmation.
        $version = ReceiptTrackingService::version($receipt->fresh());
        $this->rejected(fn () => app(ReceiptTrackingService::class)->reopen($receipt->rec_id, 'abc', true, $version, (string) Str::uuid()), 'reason');
        $this->rejected(fn () => app(ReceiptTrackingService::class)->reopen($receipt->rec_id, 'Motivo válido QA', false, $version, (string) Str::uuid()), 'confirmed');

        // Reopen via Livewire UI and verify validation + transition back to enviado.
        $component = Livewire::test(ReceiptDirectory::class)->call('show', $receipt->rec_id)->assertSee('Reabrir confirmación')
            ->call('openReopen')->call('reopenReceipt')->assertHasErrors(['reopenForm.reason', 'reopenForm.confirmed']);
        $component->set('reopenForm.reason', 'Confirmación cargada por error; fecha real pendiente')->set('reopenForm.confirmed', true)
            ->call('reopenReceipt')->assertHasNoErrors()->assertSee('Confirmación reabierta')->assertSee('Registrar entrega / confirmación');

        $receipt->refresh();
        $this->assertSame('enviado', $receipt->rec_estado);
        $this->assertSame('2026-01-24 13:30:00', $receipt->rec_fecha_envio->format('Y-m-d H:i:s'));
        $reopenEvent = $receipt->eventos()->latest('rce_id')->first();
        $this->assertSame('reabierto', $reopenEvent->rce_estado);
        $this->assertSame(3, $receipt->eventos()->count());
        $this->assertSame(1, AuditoriaLog::where('aud_accion', 'reapertura_recibo')->count());

        // Triggers remain immutable even on reopened rows (SQLite & MySQL).
        try {
            DB::transaction(fn () => DB::table('recibos_eventos')->where('rce_id', $reopenEvent->rce_id)->delete());
            $this->fail('El evento reabierto debe ser inmutable');
        } catch (QueryException) {
            $this->assertSame('reabierto', $reopenEvent->fresh()->rce_estado);
        }

        // Cannot record confirmation prior to send date, but can record corrected confirmation after send date.
        $this->rejected(fn () => $this->record($receipt, ['state' => 'confirmado', 'date' => '2026-01-24T09:00']), 'date');
        $this->record($receipt, ['state' => 'confirmado', 'date' => '2026-01-24T15:00', 'notes' => 'Confirmación corregida']);
        $this->assertSame('confirmado', $receipt->fresh()->rec_estado);
        $this->assertSame(4, $receipt->eventos()->count());

        // Reopen idempotency + token misuse + rollback + professional restriction.
        $token = (string) Str::uuid();
        $v2 = ReceiptTrackingService::version($receipt->fresh());
        $r2 = app(ReceiptTrackingService::class)->reopen($receipt->rec_id, 'Segunda revisión autorizada', true, $v2, $token);
        $audits = AuditoriaLog::count();
        $this->assertSame($r2->rce_id, app(ReceiptTrackingService::class)->reopen($receipt->rec_id, 'Segunda revisión autorizada', true, $v2, $token)->rce_id);
        $this->assertSame($audits, AuditoriaLog::count());
        $this->rejected(fn () => app(ReceiptTrackingService::class)->reopen($receipt->rec_id, 'Otro motivo distinto', true, $v2, $token), 'record');
        $this->rejected(fn () => app(ReceiptTrackingService::class)->reopen($receipt->rec_id, 'Ya está en enviado', true, ReceiptTrackingService::version($receipt->fresh()), (string) Str::uuid()), 'record');

        $this->record($receipt->fresh(), ['state' => 'confirmado', 'date' => '2026-01-24T16:00']);
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo QA reapertura'));
        try {
            app(ReceiptTrackingService::class)->reopen($receipt->rec_id, 'No debe persistir sin auditoría', true, ReceiptTrackingService::version($receipt->fresh()), (string) Str::uuid());
            $this->fail('Debe revertir');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo QA reapertura', $error->getMessage());
        }
        $this->assertSame('confirmado', $receipt->fresh()->rec_estado);

        $admin->update(['usu_rol' => 'profesional']);
        Livewire::test(ReceiptDirectory::class)->call('show', $receipt->rec_id)->assertDontSee('Reabrir confirmación')->call('openReopen')->assertForbidden();
        Livewire::test(ReceiptDirectory::class)->call('reopenReceipt')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ReceiptTrackingService::class)->reopen($receipt->rec_id, 'Profesional bloqueado', true, ReceiptTrackingService::version($receipt->fresh()), (string) Str::uuid());
    }

    public function test_presencial_postal_channel_is_supported_in_coverage_and_receipt_tracking(): void
    {
        [$receipt] = $this->fixture();

        $os = app(CatalogService::class)->save('obras-sociales', null, [
            'nombre' => 'Cobertura Postal QA',
            'porcentaje_facturacion' => '100.00',
            'requiere_recibo' => true,
            'plazo_recibo_horas' => 72,
            'recibo_canal' => 'presencial_postal',
            'recibo_destino' => 'Tucumán 949, CP 1049, CABA',
        ]);
        $this->assertSame('presencial_postal', $os->os_recibo_canal);

        $event = $this->record($receipt, [
            'channel' => 'presencial_postal',
            'destination' => 'Tucumán 949, CABA',
            'notes' => 'Enviado por correo postal',
        ]);
        $this->assertSame('presencial_postal', $event->rce_canal);
        $this->assertSame('Tucumán 949, CABA', $event->rce_destino);

        Livewire::test(ReceiptDirectory::class)
            ->call('show', $receipt->rec_id)
            ->assertSee('Presencial / correo postal')
            ->assertSee('Tucumán 949, CABA');
    }
}
