<?php

namespace Tests\Feature;

use App\Livewire\InvoiceDirectory;
use App\Livewire\Settings;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\Configuracion;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\CollectionService;
use App\Services\InvoiceAttachmentService;
use App\Services\InvoiceReplacementService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceReplacementTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = Usuario::create(['usu_nombre' => 'Reemplazos QA', 'usu_email' => 'reemplazos@example.test', 'usu_password' => 'ReemplazosSoloQA123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $clinic = Clinica::create(['cli_nombre' => 'Sede reemplazos QA', 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
        $os = ObraSocial::create(['os_nombre' => 'Cobertura reemplazos QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
        $patient = Paciente::create(['pac_codigo' => 'REP-QA', 'pac_nombre_completo' => 'Paciente reemplazos QA', 'pac_dni' => '83000001', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);
        $first = $this->invoice($patient, 1);
        $credit = $this->cancel($first);
        $second = $this->invoice($patient, 2, ['amount' => '7999.99']);

        return [$first->fresh(), $second, $credit, $patient, $user];
    }

    private function invoice(Paciente $p, int $number, array $extra = []): Factura
    {
        return app(InvoiceService::class)->register(array_replace(['institutional' => false, 'patient_id' => (string) $p->pac_id, 'clinic_id' => (string) $p->pac_cli_id, 'coverage_id' => (string) $p->pac_os_id, 'point' => '1', 'number' => (string) $number, 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '8', 'unit_value' => '1000', 'amount' => '8000', 'percentage' => '100', 'description' => 'Prestación ficticia QA'], $extra), (string) Str::uuid());
    }

    private function cancel(Factura $row): Factura
    {
        return app(InvoiceService::class)->credit($row->fac_id, ['point' => '1', 'number' => $row->fac_numero, 'issued_on' => '2026-01-21', 'description' => 'Anulación total QA'], (string) Str::uuid());
    }

    private function link(Factura $from, Factura $to, string $reason = 'Corrección del comprobante QA'): Factura
    {
        $preview = app(InvoiceReplacementService::class)->preview($from->fac_id, $to->fac_id);

        return app(InvoiceReplacementService::class)->link($from->fac_id, $to->fac_id, $reason, true, $preview['version']);
    }

    private function rejected(callable $action, string $field): void
    {
        $before = Factura::orderBy('fac_id')->get()->map->getAttributes()->all();
        $audits = AuditoriaLog::count();
        try {
            $action();
            $this->fail('Debe rechazar '.$field);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
        $this->assertSame($before, Factura::orderBy('fac_id')->get()->map->getAttributes()->all());
        $this->assertSame($audits, AuditoriaLog::count());
    }

    public function test_link_preserves_real_values_context_originals_and_credit_and_excludes_old_invoice(): void
    {
        Storage::fake('documents');
        [$first,$second,$credit] = $this->fixture();
        $media = app(InvoiceAttachmentService::class)->attach($first->fac_id, UploadedFile::fake()->image('Original QA.png'), (string) Str::uuid());
        $files = Storage::disk('documents')->allFiles();
        $context = $first->fac_contexto;
        $targetAttributes = $second->getAttributes();
        $linked = $this->link($first, $second);
        $this->assertSame('reemplazada', $linked->fac_estado);
        $this->assertSame($second->fac_id, $linked->fac_reemplazada_por_id);
        $this->assertSame($credit->fac_id, $linked->notaCredito->fac_id);
        $this->assertSame($context, $linked->fac_contexto);
        $this->assertSame('8000.00', $linked->fac_importe_bruto);
        $this->assertSame($targetAttributes, $second->fresh()->getAttributes());
        $this->assertNotNull($linked->fac_reemplazo_at);
        $this->assertSame('Corrección del comprobante QA', $linked->fac_reemplazo_motivo);
        $this->assertSame([$second->fac_id], Factura::exigibles()->pluck('fac_id')->all());
        $this->assertSame($files, Storage::disk('documents')->allFiles());
        $this->assertSame($media->id, $linked->getFirstMedia('original')->id);
        $this->assertSame([$first->fac_id], $second->fresh()->reemplazaA->pluck('fac_id')->all());
        Livewire::test(InvoiceDirectory::class)->call('show', $linked->fac_id)->assertSee('Reemplazada por')->assertSee($second->identificacion)->assertSee($credit->identificacion);
    }

    public function test_total_credit_is_required_and_incomplete_or_non_invoice_pairs_are_rejected(): void
    {
        [$first,$second,$credit,$patient] = $this->fixture();
        $third = $this->invoice($patient, 3);
        $second->update(['fac_estado' => 'cobrada']);
        $this->rejected(fn () => $this->link($second, $third), 'record');
        $this->rejected(fn () => $this->link($first, $first), 'target_id');
        $this->rejected(fn () => $this->link($credit, $second), 'target_id');
        $this->rejected(fn () => $this->link($first, $credit), 'target_id');
        $credit->update(['fac_importe_bruto' => '1.00']);
        $this->rejected(fn () => $this->link($first, $second), 'record');
        $credit->delete();
        $this->rejected(fn () => $this->link($first, $second), 'record');
    }

    public function test_administrative_replacement_without_nc_works_for_clean_exigible_invoice_and_blocks_movements(): void
    {
        [$first,$second,,$patient] = $this->fixture();
        $clean = $this->invoice($patient, 3, ['amount' => '9500.00']);
        $replacement = $this->invoice($patient, 4, ['amount' => '9500.00']);
        app(InvoiceService::class)->present($clean->fac_id, ['date' => '2026-01-22T10:00', 'channel' => 'portal', 'destination' => 'Portal QA', 'status' => 'enviada'], InvoiceService::version($clean));

        // Administrative replacement without NC via Livewire UI.
        $component = Livewire::test(InvoiceDirectory::class)->call('show', $clean->fac_id)->assertSee('Vincular factura de reemplazo')
            ->call('replaceInvoice', $clean->fac_id)->assertSee('Reemplazo administrativo sin Nota de Crédito');
        $component->set('replacementTarget', (string) $replacement->fac_id)->call('reviewReplacement')
            ->set('replacementForm.reason', 'Error administrativo en destinatario sin emisión de NC')->set('replacementForm.confirmed', true)
            ->call('saveReplacement')->assertHasNoErrors()->assertSee('Reemplazada por');

        $clean->refresh();
        $this->assertSame('reemplazada', $clean->fac_estado);
        $this->assertNull($clean->notaCredito);
        $this->assertSame($replacement->fac_id, $clean->fac_reemplazada_por_id);
        $this->assertNotContains($clean->fac_id, Factura::exigibles()->pluck('fac_id')->all());
        $this->assertContains($replacement->fac_id, Factura::exigibles()->pluck('fac_id')->all());
        $this->assertSame('Reemplazo administrativo sin NC', AuditoriaLog::where('aud_entidad', 'facturas')->where('aud_entidad_id', $clean->fac_id)->where('aud_accion', 'reemplazo_comprobante')->firstOrFail()->aud_valores_nuevos['_contexto']['modalidad']);

        // Cannot link an exigible invoice if it already has collection allocations or commissions.
        $bank = app(CollectionService::class)->register(['coverage_id' => $clean->fac_os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-25T10:00', 'op' => 'OP-REP-1', 'gross' => '9500', 'withheld' => '0', 'net' => '9500'], (string) Str::uuid());
        app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $replacement->fac_id]], (string) Str::uuid());
        $otherTarget = $this->invoice($patient, 5, ['amount' => '9500.00']);
        $this->rejected(fn () => $this->link($replacement->fresh(), $otherTarget), 'record');
        app(CollectionService::class)->deallocate($bank->cob_id, $bank->imputaciones()->firstOrFail()->imp_id, 'Desimputación para prueba de reemplazo', true, CollectionService::allocationVersion($bank->fresh(), $bank->imputaciones()->firstOrFail(), $replacement->fresh(), null));
        $linkedFromSecond = $this->link($replacement->fresh(), $otherTarget, 'Reemplazo luego de desimputar cobro');
        $this->assertSame('reemplazada', $linkedFromSecond->fac_estado);
        $this->assertSame($otherTarget->fac_id, $linkedFromSecond->fac_reemplazada_por_id);
        $this->assertSame([$otherTarget->fac_id], Factura::exigibles()->whereKey([$clean->fac_id, $replacement->fac_id, $otherTarget->fac_id])->pluck('fac_id')->all());
    }

    public function test_reason_confirmation_and_preview_are_required(): void
    {
        [$first,$second] = $this->fixture();
        $version = InvoiceReplacementService::version($first, $second);
        $this->rejected(fn () => app(InvoiceReplacementService::class)->link($first->fac_id, $second->fac_id, '', true, $version), 'reason');
        $this->rejected(fn () => app(InvoiceReplacementService::class)->link($first->fac_id, $second->fac_id, 'Motivo de prueba', false, $version), 'confirmed');
        Livewire::test(InvoiceDirectory::class)->call('replaceInvoice', $first->fac_id)->call('saveReplacement')->assertHasErrors('replacementForm.record');
    }

    public function test_stale_pair_and_new_same_state_presentation_cannot_be_overwritten(): void
    {
        [$first,$second] = $this->fixture();
        $preview = app(InvoiceReplacementService::class)->preview($first->fac_id, $second->fac_id);
        app(InvoiceService::class)->present($second->fac_id, ['date' => '2026-01-22T10:30', 'channel' => 'portal', 'destination' => 'Portal QA', 'status' => 'en_auditoria'], InvoiceService::version($second));
        $this->rejected(fn () => app(InvoiceReplacementService::class)->link($first->fac_id, $second->fac_id, 'Motivo de prueba', true, $preview['version']), 'record');
        $second->refresh();
        $preview = app(InvoiceReplacementService::class)->preview($first->fac_id, $second->fac_id);
        app(InvoiceService::class)->present($second->fac_id, ['date' => '2026-01-23T10:30', 'channel' => 'portal', 'destination' => 'Portal QA', 'status' => 'en_auditoria'], InvoiceService::version($second));
        $this->rejected(fn () => app(InvoiceReplacementService::class)->link($first->fac_id, $second->fac_id, 'Motivo de prueba', true, $preview['version']), 'record');
    }

    public function test_repeat_is_idempotent_and_existing_link_cannot_be_redirected(): void
    {
        [$first,$second,,$patient] = $this->fixture();
        $version = InvoiceReplacementService::version($first, $second);
        $linked = $this->link($first, $second);
        $audits = AuditoriaLog::count();
        $repeat = app(InvoiceReplacementService::class)->link($first->fac_id, $second->fac_id, 'Corrección del comprobante QA', true, $version);
        $this->assertSame($linked->fac_id, $repeat->fac_id);
        $this->assertSame($audits, AuditoriaLog::count());
        $third = $this->invoice($patient, 3);
        $this->rejected(fn () => $this->link($first, $third), 'record');
    }

    public function test_chain_rejects_long_cycle_and_shows_both_directions(): void
    {
        [$a,$b,,$patient] = $this->fixture();
        $this->cancel($b);
        $c = $this->invoice($patient, 3);
        $this->cancel($c);
        $d = $this->invoice($patient, 4);
        $this->link($a, $b);
        $this->link($b, $c);
        $this->rejected(fn () => $this->link($c, $a), 'target_id');
        $this->link($c, $d);
        $this->assertSame([$d->fac_id], Factura::exigibles()->pluck('fac_id')->all());
        Livewire::test(InvoiceDirectory::class)->call('show', $b->fac_id)->assertSee('Comprobantes anteriores reemplazados')->assertSee($a->identificacion)->assertSee($c->identificacion);
    }

    public function test_second_audit_failure_rolls_back_link_and_first_audit(): void
    {
        [$first,$second] = $this->fixture();
        $count = AuditoriaLog::count();
        $real = new AuditService;
        $this->mock(AuditService::class)->shouldReceive('record')->once()->withArgs(fn ($model, $action) => $action === 'reemplazo_comprobante')->andReturnUsing(fn (...$args) => $real->record(...$args));
        app(AuditService::class)->shouldReceive('record')->once()->withArgs(fn ($model, $action) => $action === 'antecedente_reemplazado')->andThrow(new \RuntimeException('QA auditoría destino'));
        try {
            $this->link($first, $second);
            $this->fail('Debe revertir');
        } catch (\RuntimeException $e) {
            $this->assertSame('QA auditoría destino', $e->getMessage());
        }
        $this->assertNull($first->fresh()->fac_reemplazada_por_id);
        $this->assertSame('anulada_nc', $first->fresh()->fac_estado);
        $this->assertSame($count, AuditoriaLog::count());
    }

    public function test_professional_can_read_but_cannot_open_review_or_confirm_replacement(): void
    {
        [$first,$second,,,$user] = $this->fixture();
        $this->link($first, $second);
        $user->update(['usu_rol' => 'profesional']);
        Livewire::test(InvoiceDirectory::class)->call('show', $first->fac_id)->assertSee('Reemplazada por')->assertDontSee('Vincular factura de reemplazo');
        Livewire::test(InvoiceDirectory::class)->call('replaceInvoice', $first->fac_id)->assertForbidden();
        Livewire::test(InvoiceDirectory::class)->call('reviewReplacement')->assertForbidden();
        Livewire::test(InvoiceDirectory::class)->call('saveReplacement')->assertForbidden();
    }

    public function test_livewire_review_selection_change_validation_and_persistence(): void
    {
        [$first,$second,,$patient] = $this->fixture();
        $third = $this->invoice($patient, 3);
        $component = Livewire::test(InvoiceDirectory::class)->call('replaceInvoice', $first->fac_id)->call('reviewReplacement')->assertHasErrors('replacementForm.target_id');
        $component->set('replacementTarget', (string) $second->fac_id)->call('reviewReplacement')->assertSee('Comparación antes de confirmar')
            ->set('replacementTarget', (string) $third->fac_id)->call('saveReplacement')->assertHasErrors('replacementForm.record');
        $component->call('reviewReplacement')->set('replacementForm.reason', 'Corrección confirmada QA')->set('replacementForm.confirmed', true)->call('saveReplacement')->assertHasNoErrors()->assertSee('Reemplazada por');
        $this->assertSame($third->fac_id, $first->fresh()->fac_reemplazada_por_id);
    }

    public function test_internal_mutex_is_not_user_preference_and_missing_mutex_fails_closed(): void
    {
        [$first,$second] = $this->fixture();
        Livewire::test(Settings::class)->assertDontSee('facturas_reemplazo_mutex');
        Configuracion::where('cfg_clave', 'facturas_reemplazo_mutex')->delete();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Falta el bloqueo de reemplazos');
        $this->link($first, $second);
    }
}
