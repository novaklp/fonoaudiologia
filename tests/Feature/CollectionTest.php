<?php

namespace Tests\Feature;

use App\Livewire\CollectionDirectory;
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
use App\Services\CollectionAttachmentService;
use App\Services\CollectionService;
use App\Services\CommissionService;
use App\Services\InvoiceService;
use App\Services\ReceiptAttachmentService;
use App\Services\ReceiptTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class CollectionTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create(['usu_nombre' => 'Cobros QA', 'usu_email' => 'cobros@example.test', 'usu_password' => 'CobrosSoloQA123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $os = ObraSocial::create(['os_nombre' => 'Cobertura cobros QA', 'os_requiere_recibo' => true, 'os_plazo_recibo_horas' => 48, 'os_porcentaje_facturacion' => '100']);
        $clinic = Clinica::create(['cli_nombre' => 'Sede cobros QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $patient = Paciente::create(['pac_codigo' => 'COB-QA', 'pac_nombre_completo' => 'Paciente cobros QA', 'pac_dni' => '93000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);

        return [$patient, $os, $user];
    }

    private function invoice(Paciente $p, string $number = '1', string $amount = '100000.00'): Factura
    {
        return app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $p->pac_id, 'clinic_id' => $p->pac_cli_id, 'coverage_id' => $p->pac_os_id, 'point' => '1', 'number' => $number, 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => $amount, 'amount' => $amount, 'percentage' => '100', 'description' => 'Factura ficticia de cobros'], (string) Str::uuid());
    }

    private function input(ObraSocial $os, array $extra = []): array
    {
        return array_replace(['coverage_id' => (string) $os->os_id, 'bank' => 'Banco ficticio QA', 'accredited_at' => '2026-01-22T14:30', 'op' => 'OP-QA-001', 'reference' => 'LOTE-QA', 'gross' => '100000', 'withheld' => '10000', 'net' => '90000', 'notes' => 'Retenciones según constancia ficticia'], $extra);
    }

    private function bank(ObraSocial $os, array $extra = []): CobroBancario
    {
        return app(CollectionService::class)->register($this->input($os, $extra), (string) Str::uuid());
    }

    private function allocate(CobroBancario $b, Factura $f, string $amount): void
    {
        app(CollectionService::class)->allocate($b->cob_id, [['invoice_id' => $f->fac_id, 'amount' => $amount]], (string) Str::uuid());
    }

    private function rejected(callable $action): void
    {
        $counts = [CobroBancario::count(), CobroImputacion::count(), AuditoriaLog::count()];
        try {
            $action();
            $this->fail('Debe rechazar sin cambios');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame($counts, [CobroBancario::count(), CobroImputacion::count(), AuditoriaLog::count()]);
    }

    public function test_guests_roles_actions_and_locked_identifiers(): void
    {
        $this->get('/cobros')->assertRedirect('/ingresar');
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p);
        $b = $this->bank($os);
        $professional = Usuario::create(['usu_nombre' => 'Consulta QA', 'usu_email' => 'consulta-cobros@example.test', 'usu_password' => 'ConsultaSoloQA123!', 'usu_rol' => 'profesional', 'usu_activo' => true]);
        $this->actingAs($professional);
        $this->get('/cobros')->assertOk()->assertDontSee('＋ Registrar cobro');
        Livewire::test(CollectionDirectory::class)->call('show', $b->cob_id)->assertSee('OP-QA-001')->call('create')->assertForbidden();
        Livewire::test(CollectionDirectory::class)->call('save')->assertForbidden();
        Livewire::test(CollectionDirectory::class)->call('allocate')->assertForbidden();
        Livewire::test(CollectionDirectory::class)->call('startDeallocation', 1)->assertForbidden();
        Livewire::test(CollectionDirectory::class)->call('deallocate')->assertForbidden();
        Livewire::test(CollectionDirectory::class)->call('attach')->assertForbidden();
        $this->assertSame('emitida', $f->fresh()->fac_estado);
    }

    public function test_exact_registration_datetime_snapshot_idempotency_and_duplicate_warning(): void
    {
        [,$os] = $this->fixture();
        $token = (string) Str::uuid();
        $data = $this->input($os);
        $s = app(CollectionService::class);
        $b = $s->register($data, $token);
        $this->assertSame('100000.00', $b->cob_importe_bruto_liquidado);
        $this->assertSame('90000.00', $b->cob_importe_neto_acreditado);
        $this->assertSame('2026-01-22 17:30', $b->cob_acreditado_at->format('Y-m-d H:i'));
        $this->assertSame($b->cob_id, $s->register(array_reverse($data, true), $token)->cob_id);
        $this->assertSame(1, CobroBancario::count());
        $this->rejected(fn () => $s->register(array_replace($data, ['op' => 'OTRA']), $token));
        $second = $this->bank($os);
        $this->assertNotEmpty($second->cob_contexto['advertencias']);
        $os->update(['os_nombre' => 'Renombrada QA', 'os_plazo_recibo_horas' => 72]);
        $this->assertSame('Cobertura cobros QA', $b->fresh()->cob_contexto['obra_social']);
        $this->assertSame(48, $b->fresh()->cob_contexto['plazo_recibo_horas']);
    }

    public function test_invalid_values_and_future_accreditation_do_not_round_or_persist(): void
    {
        [,$os] = $this->fixture();
        foreach ([['gross' => '100000.001'], ['net' => '89.999,00'], ['withheld' => '-1'], ['net' => '90000.01'], ['gross' => '0', 'net' => '0', 'withheld' => '0'], ['accredited_at' => '2099-01-01T10:00'], ['accredited_at' => '2026-02-30T12:00'], ['coverage_id' => 999999]] as $extra) {
            $this->rejected(fn () => $this->bank($os, $extra));
        }
    }

    public function test_partial_invoice_payments_are_rejected_and_net_plus_withholding_pays_in_full(): void
    {
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p);
        $small = $this->bank($os, ['gross' => '40000', 'net' => '36000', 'withheld' => '4000']);
        $this->rejected(fn () => $this->allocate($small, $f, '40000'));
        $this->rejected(fn () => app(CollectionService::class)->allocate($small->cob_id, [['invoice_id' => $f->fac_id]], (string) Str::uuid()));
        $this->assertSame('emitida', $f->fresh()->fac_estado);
        $bank = $this->bank($os, ['op' => 'OP-QA-COMPLETA']);
        $this->rejected(fn () => $this->allocate($bank, $f, '99999.99'));
        $this->rejected(fn () => $this->allocate($bank, $f, '100000.01'));
        app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $f->fac_id]], (string) Str::uuid());
        $this->assertSame('cobrada', $f->fresh()->fac_estado);
        $this->assertSame('0.00', $bank->fresh()->disponible);
        $this->assertSame('100000.00', $f->imputaciones()->firstOrFail()->imp_monto_asignado);
        $this->get('/facturas?comprobante='.$f->fac_id)->assertOk()->assertDontSee('Registrar NC total')->assertSee('Cobros registrados');
        $this->get('/cobros?factura='.$f->fac_id)->assertOk()->assertSee('OP-QA-COMPLETA');
        $this->rejected(fn () => app(InvoiceService::class)->credit($f->fac_id, ['point' => '1', 'number' => '1', 'issued_on' => '2026-01-23', 'description' => 'NC prueba'], (string) Str::uuid()));
    }

    public function test_batch_allocations_remaining_funds_and_retries(): void
    {
        [$p,$os] = $this->fixture();
        $a = $this->invoice($p, '1', '40000');
        $b = $this->invoice($p, '2', '20000');
        $bank = $this->bank($os);
        $s = app(CollectionService::class);
        $token = (string) Str::uuid();
        $items = [['invoice_id' => $a->fac_id, 'amount' => '40000'], ['invoice_id' => $b->fac_id, 'amount' => '20000']];
        $s->allocate($bank->cob_id, $items, $token);
        $this->assertSame('40000.00', $bank->fresh()->disponible);
        $this->assertSame('cobrada', $a->fresh()->fac_estado);
        $this->assertSame('cobrada', $b->fresh()->fac_estado);
        $before = AuditoriaLog::count();
        $s->allocate($bank->cob_id, array_reverse($items), $token);
        $this->assertSame(2, CobroImputacion::count());
        $this->assertSame($before, AuditoriaLog::count());
        $this->rejected(fn () => $s->allocate($bank->cob_id, [['invoice_id' => $b->fac_id, 'amount' => '1']], $token));
        $this->rejected(fn () => $this->allocate($bank, $b, '40000.01'));
        $other = $this->bank($os, ['op' => 'OP-QA-003']);
        $this->rejected(fn () => $s->allocate($other->cob_id, $items, $token));
    }

    public function test_scope_duplicates_overpayment_and_full_batch_rollback(): void
    {
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p, '1', '10');
        $g = $this->invoice($p, '2', '20');
        $bank = $this->bank($os);
        foreach ([[['invoice_id' => $f->fac_id, 'amount' => '11']], [['invoice_id' => $f->fac_id, 'amount' => '10'], ['invoice_id' => $g->fac_id, 'amount' => '21']], [['invoice_id' => $f->fac_id, 'amount' => '1'], ['invoice_id' => $f->fac_id, 'amount' => '1']], [['invoice_id' => 999999, 'amount' => '1']], [['invoice_id' => $f->fac_id, 'amount' => '0.001']], [['invoice_id' => $f->fac_id, 'amount' => '0']]] as $items) {
            $this->rejected(fn () => app(CollectionService::class)->allocate($bank->cob_id, $items, (string) Str::uuid()));
        }
        $other = ObraSocial::create(['os_nombre' => 'Otra cobertura QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $wrong = $this->bank($other);
        $this->rejected(fn () => $this->allocate($wrong, $f, '1'));
        $this->assertSame('emitida', $f->fresh()->fac_estado);
        $this->assertSame(0, CobroImputacion::count());
        $nc = app(InvoiceService::class)->credit($f->fac_id, ['point' => '1', 'number' => '1', 'issued_on' => '2026-01-23', 'description' => 'NC prueba'], (string) Str::uuid());
        $this->rejected(fn () => $this->allocate($bank, $f, '1'));
        $this->rejected(fn () => $this->allocate($bank, $nc, '1'));
        $g->update(['fac_estado' => 'reemplazada']);
        $this->rejected(fn () => $this->allocate($bank, $g, '1'));
    }

    public function test_registration_and_every_allocation_audit_are_atomic(): void
    {
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p);
        $bank = $this->bank($os);
        $count = AuditoriaLog::count();
        foreach ([1, 2, 3] as $failAt) {
            $real = new AuditService;
            $calls = 0;
            $mock = \Mockery::mock(AuditService::class);
            $mock->shouldReceive('record')->andReturnUsing(function (...$args) use ($real, &$calls, $failAt) {
                if (++$calls === $failAt) {
                    throw new \RuntimeException('Fallo QA');
                }$real->record(...$args);
            });
            app()->instance(AuditService::class, $mock);
            try {
                $this->allocate($bank, $f, '100000');
                $this->fail();
            } catch (\RuntimeException $e) {
                $this->assertSame('Fallo QA', $e->getMessage());
            }
            $this->assertSame(0, CobroImputacion::count());
            $this->assertSame('emitida', $f->fresh()->fac_estado);
            $this->assertSame($count, AuditoriaLog::count());
            app()->forgetInstance(AuditService::class);
        }
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo registro'));
        try {
            $this->bank($os);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertSame('Fallo registro', $e->getMessage());
        }$this->assertSame(1, CobroBancario::count());
    }

    public function test_private_original_scope_integrity_idempotency_and_compensation(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [,$os] = $this->fixture();
        $a = $this->bank($os);
        $b = $this->bank($os, ['op' => 'OP2']);
        $file = UploadedFile::fake()->image('Transferencia QA.png', 10, 10);
        $token = (string) Str::uuid();
        $s = app(CollectionAttachmentService::class);
        $media = $s->attach($a->cob_id, $file, $token);
        $this->assertSame($media->id, $s->attach($a->cob_id, $file, $token)->id);
        $this->get($media->getUrl())->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->get('/cobros/'.$b->cob_id.'/archivos/'.$media->id)->assertNotFound();
        $files = Storage::disk('documents')->allFiles();
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo adjunto'));
        try {
            $s->attach($a->cob_id, $file, (string) Str::uuid());
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertSame('Fallo adjunto', $e->getMessage());
        }$this->assertSame($files, Storage::disk('documents')->allFiles());
        Storage::disk('documents')->put($media->getPathRelativeToRoot(), 'modificado');
        $this->get($media->getUrl())->assertStatus(409);
        $this->post('/salir');
        $this->get($media->getUrl())->assertRedirect('/ingresar');
    }

    public function test_livewire_validation_registration_distribution_and_filters(): void
    {
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p);
        $component = Livewire::test(CollectionDirectory::class)->call('create')->call('save')->assertHasErrors(['form.bank', 'form.gross']);
        $component->set('form', $this->input($os))->call('save')->assertHasNoErrors()->assertSet('showDetails', true)->assertSee('OP-QA-001');
        $component->call('allocate')->assertHasErrors(['allocation.items']);
        $component->set('selectedInvoices', [(string) $f->fac_id])->call('allocate')->assertHasNoErrors()->assertSee('Imputaciones conservadas');
        $this->assertSame('cobrada', $f->fresh()->fac_estado);
        Livewire::test(CollectionDirectory::class)->set('search', 'NO-EXISTE')->assertSee('Sin cobros para mostrar')->call('clearFilters')->assertSee('OP-QA-001');
    }

    public function test_internal_mutex_and_removal_are_not_available_in_settings(): void
    {
        [,$os] = $this->fixture();
        $this->get('/configuracion')->assertOk()->assertDontSee('cobros_mutex');
        DB::table('configuraciones')->where('cfg_clave', 'cobros_mutex')->delete();
        try {
            $this->bank($os);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('bloqueo interno', $e->getMessage());
        }$this->assertSame(0, CobroBancario::count());
    }

    public function test_selected_bank_cannot_be_replaced_by_client(): void
    {
        [,$os] = $this->fixture();
        $bank = $this->bank($os);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)->set('selected', 999999);
    }

    public function test_retry_from_other_actor_and_private_professional_download(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [,$os] = $this->fixture();
        $data = $this->input($os);
        $token = (string) Str::uuid();
        $bank = app(CollectionService::class)->register($data, $token);
        $media = app(CollectionAttachmentService::class)->attach($bank->cob_id, UploadedFile::fake()->image('Respaldo QA.png', 10, 10), (string) Str::uuid());
        $user = Usuario::create(['usu_nombre' => 'Otro admin QA', 'usu_email' => 'otro-admin-cobros@example.test', 'usu_password' => 'OtroAdminSoloQA123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $this->rejected(fn () => app(CollectionService::class)->register($data, $token));
        $user->update(['usu_rol' => 'profesional']);
        $this->actingAs($user->fresh());
        $this->get($media->getUrl())->assertOk();
        Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)->assertSee('Respaldo QA.png')->assertDontSee('Confirmar imputación');
    }

    public function test_receipt_deadline_is_readable_by_professional_without_mutating_records(): void
    {
        [$patient, $os] = $this->fixture();
        $bank = $this->bank($os);
        $before = $bank->fresh()->getAttributes();
        $logs = AuditoriaLog::count();
        $receipts = ReciboCobro::count();
        $os->update(['os_plazo_recibo_horas' => 72, 'os_requiere_recibo' => false]);
        $professional = Usuario::create(['usu_nombre' => 'Consulta plazo QA', 'usu_email' => 'plazo@example.test', 'usu_password' => 'SoloPlazoQA123!', 'usu_rol' => 'profesional', 'usu_activo' => true]);
        $this->actingAs($professional);
        Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)
            ->assertSee('24/01/2026 14:30')->assertSee('48 horas corridas')
            ->assertSee('no confirma envío ni recepción')->assertDontSee('Registrar cobro');
        $this->assertSame($before, $bank->fresh()->getAttributes());
        $this->assertSame($logs, AuditoriaLog::count());
        $this->assertSame($receipts, ReciboCobro::count());
    }

    public function test_multiple_complete_invoices_exceeding_bank_funds_leave_everything_unchanged(): void
    {
        [$p,$os] = $this->fixture();
        $a = $this->invoice($p, '1', '60000');
        $b = $this->invoice($p, '2', '60000');
        $bank = $this->bank($os);
        $this->rejected(fn () => app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $a->fac_id], ['invoice_id' => $b->fac_id]], (string) Str::uuid()));
        $this->assertSame('emitida', $a->fresh()->fac_estado);
        $this->assertSame('emitida', $b->fresh()->fac_estado);
    }

    public function test_malformed_selection_is_rejected_without_render_error_or_mutation(): void
    {
        [,$os] = $this->fixture();
        $bank = $this->bank($os);
        Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)
            ->set('selectedInvoices', [['bad' => 'id']])->call('allocate')->assertHasErrors(['allocation.items.0.invoice_id'])->assertSee('factura seleccionada');
        $this->assertSame(0, CobroImputacion::count());
    }

    public function test_legacy_partial_is_preserved_but_cannot_receive_new_allocations(): void
    {
        [$p,$os] = $this->fixture();
        $f = $this->invoice($p, '1', '100');
        $bank = $this->bank($os);
        $token = (string) Str::uuid();
        $legacy = CobroImputacion::create(['imp_cob_id' => $bank->cob_id, 'imp_fac_id' => $f->fac_id, 'imp_monto_asignado' => '40', 'imp_carga_id' => $token, 'imp_usu_id' => auth()->id()]);
        $before = $legacy->fresh()->getAttributes();
        $this->rejected(fn () => $this->allocate($bank, $f, '100'));
        app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $f->fac_id, 'amount' => '40']], $token);
        $this->assertSame($before, $legacy->fresh()->getAttributes());
        $this->assertSame(1, CobroImputacion::count());
        $this->assertSame('emitida', $f->fresh()->fac_estado);
    }

    public function test_deallocation_restores_invoice_state_and_bank_balance_cancels_pending_receipt_and_rolls_back(): void
    {
        [$p, $os] = $this->fixture();
        $fPresented = $this->invoice($p, '1', '40000.00');
        $fPlain = $this->invoice($p, '2', '60000.00');
        app(InvoiceService::class)->present($fPresented->fac_id, ['date' => '2026-01-21T10:00', 'channel' => 'portal', 'destination' => 'Portal QA', 'status' => 'aprobada'], InvoiceService::version($fPresented));
        $bank = $this->bank($os);
        app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $fPresented->fac_id], ['invoice_id' => $fPlain->fac_id]], (string) Str::uuid());

        $this->assertSame('cobrada', $fPresented->fresh()->fac_estado);
        $this->assertSame('cobrada', $fPlain->fresh()->fac_estado);
        $this->assertSame('0.00', $bank->fresh()->disponible);
        $this->assertSame(2, ReciboCobro::count());

        $impPresented = CobroImputacion::where('imp_fac_id', $fPresented->fac_id)->firstOrFail();
        $receiptPresented = ReciboCobro::where('rec_fac_id', $fPresented->fac_id)->firstOrFail();
        $version = CollectionService::allocationVersion($bank->fresh(), $impPresented, $fPresented->fresh(), $receiptPresented);

        // Validation: short reason, unchecked confirmation, stale version.
        $this->rejected(fn () => app(CollectionService::class)->deallocate($bank->cob_id, $impPresented->imp_id, 'err', true, $version));
        $this->rejected(fn () => app(CollectionService::class)->deallocate($bank->cob_id, $impPresented->imp_id, 'Imputación incorrecta', false, $version));
        $this->rejected(fn () => app(CollectionService::class)->deallocate($bank->cob_id, $impPresented->imp_id, 'Imputación incorrecta', true, str_repeat('a', 64)));

        // Deallocation rollback on audit failure.
        $count = AuditoriaLog::count();
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo QA desimputación'));
        try {
            app(CollectionService::class)->deallocate($bank->cob_id, $impPresented->imp_id, 'No debe persistir sin auditoría', true, $version);
            $this->fail('Debe revertir');
        } catch (\RuntimeException $e) {
            $this->assertSame('Fallo QA desimputación', $e->getMessage());
        }
        app()->forgetInstance(AuditService::class);
        $this->assertSame($count, AuditoriaLog::count());
        $this->assertSame('cobrada', $fPresented->fresh()->fac_estado);
        $this->assertSame(2, CobroImputacion::count());

        // Livewire locked property guard + successful deallocation restoring aprobada & cancelling unacted receipt task.
        try {
            Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)->call('startDeallocation', $impPresented->imp_id)->set('deallocationId', 999999);
            $this->fail('El identificador de imputación debe estar bloqueado');
        } catch (CannotUpdateLockedPropertyException) {
            $this->assertSame(2, CobroImputacion::count());
        }

        Livewire::test(CollectionDirectory::class)->call('show', $bank->cob_id)->call('startDeallocation', $impPresented->imp_id)
            ->call('deallocate')->assertHasErrors(['deallocationForm.reason', 'deallocationForm.confirmed'])
            ->set('deallocationForm.reason', 'Factura cargada al lote equivocado')->set('deallocationForm.confirmed', true)
            ->call('deallocate')->assertHasNoErrors()->assertSee('Imputación anulada');

        $this->assertSame('aprobada', $fPresented->fresh()->fac_estado);
        $this->assertSame('40000.00', $bank->fresh()->disponible);
        $this->assertNull(CobroImputacion::find($impPresented->imp_id));
        $this->assertNull(ReciboCobro::find($receiptPresented->rec_id));
        $this->assertSame(1, AuditoriaLog::where('aud_accion', 'tarea_recibo_anulada')->count());
        $this->assertSame(1, AuditoriaLog::where('aud_accion', 'desimputacion_cobro')->count());
        $this->assertSame(1, AuditoriaLog::where('aud_accion', 'anulacion_imputacion')->count());

        // Second invoice without presentations returns to emitida, and freed funds can be reallocated.
        $impPlain = CobroImputacion::where('imp_fac_id', $fPlain->fac_id)->firstOrFail();
        $receiptPlain = ReciboCobro::where('rec_fac_id', $fPlain->fac_id)->firstOrFail();
        app(CollectionService::class)->deallocate($bank->cob_id, $impPlain->imp_id, 'Corrección de segunda factura sin presentación', true, CollectionService::allocationVersion($bank->fresh(), $impPlain, $fPlain->fresh(), $receiptPlain));
        $this->assertSame('emitida', $fPlain->fresh()->fac_estado);
        $this->assertSame('100000.00', $bank->fresh()->disponible);
        $this->assertSame(0, ReciboCobro::count());

        $this->allocate($bank->fresh(), $fPresented->fresh(), '40000.00');
        $this->assertSame('cobrada', $fPresented->fresh()->fac_estado);
    }

    public function test_deallocation_blocks_when_commission_exists_or_receipt_has_events_or_media(): void
    {
        Storage::fake('documents');
        Storage::fake('document_uploads');
        [$p, $os] = $this->fixture();

        // Case 1: Receipt has enviado/confirmado tracking -> blocked.
        $fSent = $this->invoice($p, '10', '30000.00');
        $fAttachment = $this->invoice($p, '11', '30000.00');
        $bank = $this->bank($os);
        app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $fSent->fac_id], ['invoice_id' => $fAttachment->fac_id]], (string) Str::uuid());

        $recSent = ReciboCobro::where('rec_fac_id', $fSent->fac_id)->firstOrFail();
        app(ReceiptTrackingService::class)->record($recSent->rec_id, ['state' => 'enviado', 'date' => '2026-01-24T10:00', 'channel' => 'email', 'destination' => 'recibos@example.test', 'notes' => 'Enviado QA'], ReceiptTrackingService::version($recSent), (string) Str::uuid());
        $impSent = CobroImputacion::where('imp_fac_id', $fSent->fac_id)->firstOrFail();
        $this->rejected(fn () => app(CollectionService::class)->deallocate($bank->cob_id, $impSent->imp_id, 'Intento con recibo enviado', true, CollectionService::allocationVersion($bank->fresh(), $impSent, $fSent->fresh(), $recSent->fresh())));

        // Case 2: Receipt sin_solicitud has attached media -> blocked.
        $recAtt = ReciboCobro::where('rec_fac_id', $fAttachment->fac_id)->firstOrFail();
        app(ReceiptAttachmentService::class)->attach($recAtt->rec_id, UploadedFile::fake()->image('Recibo QA.png', 10, 10), (string) Str::uuid());
        $impAtt = CobroImputacion::where('imp_fac_id', $fAttachment->fac_id)->firstOrFail();
        $this->rejected(fn () => app(CollectionService::class)->deallocate($bank->cob_id, $impAtt->imp_id, 'Intento con archivo en recibo', true, CollectionService::allocationVersion($bank->fresh(), $impAtt, $fAttachment->fresh(), $recAtt->fresh())));

        // Case 3: Invoice has settled commission -> blocked.
        $osNoReceipt = ObraSocial::create(['os_nombre' => 'Cobertura sin recibo QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $clinic = Clinica::findOrFail($p->pac_cli_id);
        $p2 = Paciente::create(['pac_codigo' => 'COM-BLK', 'pac_nombre_completo' => 'Paciente con comisión', 'pac_dni' => '93000099', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $osNoReceipt->os_id, 'pac_estado' => 'activo']);
        $fCom = $this->invoice($p2, '12', '100.00');
        $bankCom = $this->bank($osNoReceipt, ['op' => 'OP-COM-BLK', 'gross' => '100.00', 'withheld' => '0.00', 'net' => '100.00']);
        $this->allocate($bankCom, $fCom, '100.00');
        $commissionInput = ['clinic_id' => $clinic->cli_id, 'date' => '2026-01-25', 'reference' => 'Hoja bloqueada', 'notes' => '', 'ioma_total' => '0', 'private_total' => '0', 'items' => [['invoice_id' => $fCom->fac_id, 'net_base' => '100.00', 'amount' => '25.00']]];
        $preview = app(CommissionService::class)->preview($commissionInput);
        app(CommissionService::class)->register($commissionInput, $preview['version'], (string) Str::uuid(), true);

        $impCom = CobroImputacion::where('imp_fac_id', $fCom->fac_id)->firstOrFail();
        $this->rejected(fn () => app(CollectionService::class)->deallocate($bankCom->cob_id, $impCom->imp_id, 'Intento con comisión ya rendida', true, CollectionService::allocationVersion($bankCom->fresh(), $impCom, $fCom->fresh(), null)));
        $this->assertSame('cobrada', $fCom->fresh()->fac_estado);
    }

    public function test_collection_form_calculates_exact_net_stores_issuer_and_filters_by_month(): void
    {
        [, $os] = $this->fixture();

        Livewire::test(CollectionDirectory::class)
            ->call('create')
            ->assertSet('form.withheld', '0.00')
            ->set('form.coverage_id', (string) $os->os_id)
            ->set('form.bank', 'Banco Provincia / BIP')
            ->set('form.accredited_at', '2026-01-20T10:15')
            ->set('form.op', 'OP.7038495')
            ->set('form.reference', '482816')
            ->set('form.issuer', 'O.S.P.E.S.G.Y P.E.')
            ->set('form.gross', '1000.00')
            ->assertSet('form.net', '1000.00')
            ->set('form.withheld', '50.25')
            ->assertSet('form.net', '949.75')
            ->call('save')
            ->assertHasNoErrors();

        $saved = CobroBancario::where('cob_op_numero', 'OP.7038495')->firstOrFail();
        $this->assertSame('O.S.P.E.S.G.Y P.E.', $saved->cob_contexto['emisor_extracto']);
        $this->assertSame('949.75', $saved->cob_importe_neto_acreditado);

        Livewire::test(CollectionDirectory::class)
            ->set('period', '2026-01')
            ->assertSee('OP.7038495')
            ->set('period', '2026-02')
            ->assertDontSee('OP.7038495')
            ->assertSee('Limpiar filtros')
            ->call('clearFilters')
            ->assertSee('OP.7038495');
    }
}
