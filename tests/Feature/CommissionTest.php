<?php

namespace Tests\Feature;

use App\Livewire\CommissionDirectory;
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\ComisionDetalle;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\CollectionService;
use App\Services\CommissionService;
use App\Services\InvoiceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class CommissionTest extends TestCase
{
    use RefreshDatabase;

    private int $number = 0;

    private function fixture(string $percentage = '25'): array
    {
        $user = Usuario::create(['usu_nombre' => 'Comisiones QA', 'usu_email' => 'comisiones@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($user);
        $clinic = Clinica::create(['cli_nombre' => 'Sede comisiones QA', 'cli_porcentaje_comision' => $percentage, 'cli_es_propio' => false]);
        $coverage = ObraSocial::create(['os_nombre' => 'Cobertura comisiones QA', 'os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);

        return [$clinic, $coverage, $user];
    }

    private function invoice(Clinica $clinic, ObraSocial $coverage, ?Paciente $patient = null, string $period = '2026-01'): Factura
    {
        $number = ++$this->number;
        $patient ??= Paciente::create(['pac_codigo' => 'COM-QA-'.$number, 'pac_nombre_completo' => 'Paciente comisión QA '.$number, 'pac_dni' => (string) (99700000 + $number), 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $coverage->os_id, 'pac_estado' => 'activo']);

        return app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $patient->pac_id, 'clinic_id' => $clinic->cli_id, 'coverage_id' => $coverage->os_id, 'point' => '1', 'number' => (string) $number, 'issued_on' => '2026-01-20', 'period' => $period, 'sessions' => '1', 'unit_value' => '100.30', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Prestaciones ficticias de comisión'], (string) Str::uuid());
    }

    private function pay(ObraSocial $coverage, array $invoices, array $extra = [])
    {
        $bank = app(CollectionService::class)->register(array_replace(['coverage_id' => $coverage->os_id, 'bank' => 'Banco comisiones QA', 'accredited_at' => '2026-01-23T14:30', 'op' => 'COM-QA-'.Str::uuid(), 'gross' => count($invoices) === 2 ? '200.60' : '100.30', 'withheld' => count($invoices) === 2 ? '20.60' : '10.30', 'net' => count($invoices) === 2 ? '180.00' : '90.00'], $extra), (string) Str::uuid());
        app(CollectionService::class)->allocate($bank->cob_id, array_map(fn ($invoice) => ['invoice_id' => $invoice->fac_id], $invoices), (string) Str::uuid());

        return $bank;
    }

    private function input(Clinica $clinic, array $invoices, array $extra = []): array
    {
        return array_replace(['clinic_id' => $clinic->cli_id, 'date' => '2026-01-25', 'reference' => 'Hoja ficticia QA', 'notes' => '',
            'items' => array_map(fn ($invoice) => ['invoice_id' => $invoice->fac_id, 'net_base' => '90.00', 'amount' => '22.50'], $invoices)], $extra);
    }

    private function record(array $input, ?string $token = null): LiquidacionClinica
    {
        $service = app(CommissionService::class);
        $preview = $service->preview($input);

        return $service->register($input, $preview['version'], $token ?? (string) Str::uuid(), true);
    }

    private function rejected(callable $action, string $field): void
    {
        $before = [LiquidacionClinica::count(), ComisionDetalle::count(), AuditoriaLog::count()];
        try {
            $action();
            $this->fail('Debió rechazar '.$field);
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());
        }
        $this->assertSame($before, [LiquidacionClinica::count(), ComisionDetalle::count(), AuditoriaLog::count()]);
    }

    public function test_subset_complete_payment_preserves_accounting_and_historical_context(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $first = $this->invoice($clinic, $coverage);
        $second = $this->invoice($clinic, $coverage);
        $bank = $this->pay($coverage, [$first, $second]);
        $before = [$first->fresh()->getAttributes(), $bank->fresh()->getAttributes()];
        $clinic->update(['cli_porcentaje_comision' => '30']);
        $settlement = $this->record($this->input($clinic, [$first]));
        $detail = $settlement->detalles()->firstOrFail();
        $this->assertSame('25.00', $detail->com_porcentaje);
        $this->assertSame('90.00', $detail->com_base_neta);
        $this->assertSame('22.5', $detail->com_contexto['reference']);
        $this->assertSame('22.50', $detail->com_monto_esperado);
        $this->assertSame('22.50', $detail->com_monto_pagado);
        $this->assertSame('22.50', $settlement->liq_monto_entregado);
        $this->assertSame('0.00', $settlement->liq_ioma_incluido);
        $this->assertSame($before, [$first->fresh()->getAttributes(), $bank->fresh()->getAttributes()]);
        $this->assertSame([$second->fac_id], app(CommissionService::class)->pendingQuery($clinic->cli_id)->pluck('fac_id')->all());
        $this->record($this->input($clinic, [$second]));
        $this->assertSame(0, app(CommissionService::class)->pendingQuery($clinic->cli_id)->count());
        $clinic->update(['cli_nombre' => 'Sede cambiada']);
        $first->pac->update(['pac_nombre_completo' => 'Nombre actual cambiado']);
        Livewire::test(CommissionDirectory::class)->call('show', $settlement->liq_id)->assertSee('Sede comisiones QA')->assertSee('Paciente comisión QA 1')->assertSee('Base neta')->assertDontSee('Nombre actual cambiado');
    }

    public function test_exact_reference_is_not_rounded_and_zero_percentage_allows_manual_amount(): void
    {
        [$clinic, $coverage] = $this->fixture('25.55');
        $invoice = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$invoice], ['net' => '90.01', 'withheld' => '10.29']);
        $input = $this->input($clinic, [$invoice]);
        $input['items'][0] = ['invoice_id' => $invoice->fac_id, 'net_base' => '90,01', 'amount' => '23'];
        $detail = $this->record($input)->detalles()->firstOrFail();
        $this->assertSame('22.997555', $detail->com_contexto['reference']);
        $this->assertSame('23.00', $detail->com_monto_pagado);
        $clinic->update(['cli_porcentaje_comision' => '0']);
        $zero = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$zero]);
        $input = $this->input($clinic, [$zero]);
        $input['items'][0]['amount'] = '7.13';
        $this->assertSame('0.00', app(CommissionService::class)->candidate($zero->fresh())['percentage']);
        $manual = $this->record($input)->detalles()->firstOrFail();
        $this->assertSame('0', $manual->com_contexto['reference']);
        $this->assertSame('7.13', $manual->com_monto_pagado);
    }

    public function test_manual_bases_are_not_prorated_and_cannot_exceed_net_remaining_on_bank(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $first = $this->invoice($clinic, $coverage);
        $second = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$first, $second]);
        $input = $this->input($clinic, [$first]);
        $input['items'][0]['net_base'] = '100.00';
        $this->record($input);
        $this->rejected(fn () => $this->record($this->input($clinic, [$second])), 'items');
        $input = $this->input($clinic, [$second]);
        $input['items'][0]['net_base'] = '70.00';
        $this->record($input);
        $this->assertSame(['100.00', '70.00'], ComisionDetalle::orderBy('com_id')->get()->pluck('com_base_neta')->all());
    }

    public function test_same_patient_period_and_invoice_cannot_be_paid_twice(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $first = $this->invoice($clinic, $coverage);
        $second = $this->invoice($clinic, $coverage, $first->pac);
        $this->pay($coverage, [$first, $second]);
        $this->rejected(fn () => $this->record($this->input($clinic, [$first, $second])), 'items');
        $this->record($this->input($clinic, [$first]));
        $this->rejected(fn () => $this->record($this->input($clinic, [$first])), 'record');
        $this->rejected(fn () => $this->record($this->input($clinic, [$second])), 'record');
        $this->assertSame(0, app(CommissionService::class)->pendingQuery($clinic->cli_id)->count());
    }

    public function test_invalid_states_clinic_context_dates_and_decimal_amounts_never_write(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $invoice = $this->invoice($clinic, $coverage);
        $this->rejected(fn () => $this->record($this->input($clinic, [$invoice])), 'record');
        $this->pay($coverage, [$invoice]);
        $this->rejected(fn () => $this->record($this->input($clinic, [$invoice], ['date' => '2099-01-01'])), 'date');
        $this->rejected(fn () => $this->record($this->input($clinic, [$invoice], ['date' => '2026-01-22'])), 'date');
        $other = Clinica::create(['cli_nombre' => 'Otra sede QA', 'cli_porcentaje_comision' => '30', 'cli_es_propio' => false]);
        $this->rejected(fn () => $this->record($this->input($other, [$invoice])), 'items');
        foreach (['1.005', '-1', '1e3', '1.000,00', '0'] as $amount) {
            $input = $this->input($clinic, [$invoice]);
            $input['items'][0]['amount'] = $amount;
            $this->rejected(fn () => $this->record($input), 'items');
        }
        $input = $this->input($clinic, [$invoice]);
        $input['items'][0]['net_base'] = '100.31';
        $this->rejected(fn () => $this->record($input), 'items');
        $invoice->update(['fac_contexto' => []]);
        $this->rejected(fn () => $this->record($this->input($clinic, [$invoice])), 'record');
    }

    public function test_idempotent_retry_uses_canonical_data_and_rejects_other_input_or_actor(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $invoice = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$invoice]);
        $input = $this->input($clinic, [$invoice]);
        $service = app(CommissionService::class);
        $input['reference'] = $input['notes'] = '0';
        $preview = $service->preview($input);
        $token = (string) Str::uuid();
        $settlement = $service->register($input, $preview['version'], $token, true);
        $this->assertSame('0', $settlement->liq_referencia_hoja);
        $this->assertSame('0', $settlement->liq_observaciones);
        $audits = AuditoriaLog::count();
        $input['items'][0]['net_base'] = '90,00';
        $this->assertSame($settlement->liq_id, $service->register($input, $preview['version'], $token, true)->liq_id);
        $this->assertSame($audits, AuditoriaLog::count());
        $changed = $input;
        $changed['notes'] = 'Diferente';
        $this->rejected(fn () => $service->register($changed, $preview['version'], $token, true), 'record');
        $other = Usuario::create(['usu_nombre' => 'Otro admin QA', 'usu_email' => 'otro-comisiones@example.test', 'usu_password' => 'SoloQA123456!', 'usu_rol' => 'admin', 'usu_activo' => true]);
        $this->actingAs($other);
        $this->rejected(fn () => $service->register($input, $preview['version'], $token, true), 'record');
    }

    public function test_review_version_explicit_confirmation_and_audit_failure_protect_entire_batch(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $first = $this->invoice($clinic, $coverage);
        $second = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$first, $second]);
        $input = $this->input($clinic, [$first, $second]);
        $service = app(CommissionService::class);
        $preview = $service->preview($input);
        $this->rejected(fn () => $service->register($input, $preview['version'], (string) Str::uuid(), false), 'confirmed');
        $clinic->update(['cli_nombre' => 'Nombre cambiado antes de pagar']);
        $this->rejected(fn () => $service->register($input, $preview['version'], (string) Str::uuid(), true), 'record');
        $before = AuditoriaLog::count();
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo QA rendición'));
        try {
            $this->record($input);
            $this->fail('Debe revertir todo');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo QA rendición', $error->getMessage());
        }
        $this->assertSame(0, LiquidacionClinica::count());
        $this->assertSame(0, ComisionDetalle::count());
        $this->assertSame($before, AuditoriaLog::count());
    }

    public function test_unknown_legacy_bases_on_same_bank_require_review(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $first = $this->invoice($clinic, $coverage);
        $second = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$first, $second]);
        $legacy = LiquidacionClinica::create(['liq_cli_id' => $clinic->cli_id, 'liq_fecha_rendicion' => '2026-01-24', 'liq_monto_entregado' => '22.50', 'liq_ioma_incluido' => '0', 'liq_particulares_incluido' => '0']);
        ComisionDetalle::create(['com_liq_id' => $legacy->liq_id, 'com_fac_id' => $first->fac_id, 'com_pac_id' => $first->fac_pac_id, 'com_periodo' => $first->fac_periodo, 'com_monto_esperado' => '22.50', 'com_monto_pagado' => '22.50', 'com_tipo' => 'normal']);
        $this->rejected(fn () => $this->record($this->input($clinic, [$second])), 'items');
        $this->assertNull($legacy->fresh()->liq_contexto);
    }

    public function test_livewire_selects_locked_resources_reviews_and_records_then_professional_is_read_only(): void
    {
        [$clinic, $coverage, $user] = $this->fixture();
        $invoice = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$invoice]);
        $component = Livewire::test(CommissionDirectory::class)->call('create')->set('draft.clinic_id', (string) $clinic->cli_id)->call('addInvoice', $invoice->fac_id)
            ->call('reviewPayment')->assertHasErrors('draft.date')->set('draft.date', '2026-01-25')
            ->set('entries.'.$invoice->fac_id.'.net_base', '90')->set('entries.'.$invoice->fac_id.'.amount', '22.50')
            ->call('reviewPayment')->assertHasNoErrors()->assertSet('review.total', '22.50')
            ->call('save')->assertHasErrors('draft.confirmed')->set('confirmed', true)->call('save')->assertHasNoErrors();
        $this->assertSame(1, LiquidacionClinica::count());
        $component->assertSee('Base neta')->assertSee('Paciente comisión QA 1');
        foreach (['invoiceIds' => [999], 'operationToken' => (string) Str::uuid(), 'review' => ['version' => 'falso']] as $property => $value) {
            try {
                Livewire::test(CommissionDirectory::class)->call('create')->set($property, $value);
                $this->fail('Debe bloquear '.$property);
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertSame(1, LiquidacionClinica::count());
            }
        }
        $user->update(['usu_rol' => 'profesional']);
        Livewire::test(CommissionDirectory::class)->assertDontSee('Registrar rendición')->call('create')->assertForbidden();
        Livewire::test(CommissionDirectory::class)->call('reviewPayment')->assertForbidden();
        Livewire::test(CommissionDirectory::class)->call('save')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(CommissionService::class)->preview($this->input($clinic, [$invoice]));
    }

    public function test_six_of_eight_complete_commissions_leave_two_pending(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $invoices = [];
        for ($index = 0; $index < 8; $index++) {
            $invoices[] = $this->invoice($clinic, $coverage);
        }
        $this->pay($coverage, $invoices, ['gross' => '802.40', 'net' => '720.00', 'withheld' => '82.40']);
        $settlement = $this->record($this->input($clinic, array_slice($invoices, 0, 6)));
        $this->assertSame('135.00', $settlement->liq_monto_entregado);
        $this->assertSame(6, $settlement->detalles()->count());
        $this->assertSame([$invoices[6]->fac_id, $invoices[7]->fac_id], app(CommissionService::class)->pendingQuery($clinic->cli_id)->orderBy('fac_id')->pluck('fac_id')->all());
        foreach ($settlement->detalles as $detail) {
            $this->assertSame($detail->com_monto_esperado, $detail->com_monto_pagado);
        }
    }

    public function test_draft_item_injection_cannot_replace_locked_selection(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $selected = $this->invoice($clinic, $coverage);
        $other = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$selected, $other]);
        $component = Livewire::test(CommissionDirectory::class)->call('create')->set('draft.clinic_id', (string) $clinic->cli_id)->set('draft.date', '2026-01-25')
            ->call('addInvoice', $selected->fac_id)->set('entries.'.$selected->fac_id.'.net_base', '90')->set('entries.'.$selected->fac_id.'.amount', '22.50')
            ->set('draft.items', [['invoice_id' => $other->fac_id, 'net_base' => '90', 'amount' => '999']])
            ->call('reviewPayment')->assertHasNoErrors()->assertSet('review.rows.0.id', $selected->fac_id)->assertSet('review.total', '22.50')
            ->set('entries.'.$selected->fac_id.'.amount', '20')->assertSet('review', null)->call('save')->assertHasErrors('draft.record');
        $this->assertSame(0, LiquidacionClinica::count());
    }

    public function test_institutional_zero_percentage_can_record_manual_commission_without_fictitious_patient(): void
    {
        [$clinic, $coverage] = $this->fixture('0');
        $invoice = app(InvoiceService::class)->register(['institutional' => true, 'patient_id' => null, 'clinic_id' => $clinic->cli_id, 'coverage_id' => $coverage->os_id,
            'point' => '2', 'number' => '1', 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '0', 'unit_value' => '0', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Institucional ficticia QA'], (string) Str::uuid());
        $this->pay($coverage, [$invoice]);
        $input = $this->input($clinic, [$invoice]);
        $input['items'][0]['amount'] = '10.00';
        $detail = $this->record($input)->detalles()->firstOrFail();
        $this->assertNull($detail->com_pac_id);
        $this->assertSame('0.00', $detail->com_porcentaje);
        $this->assertSame('10.00', $detail->com_monto_pagado);
    }

    public function test_normal_settlement_sums_optional_ioma_and_private_amounts_and_rejects_invalid_values(): void
    {
        [$clinic, $coverage] = $this->fixture();
        $invoice = $this->invoice($clinic, $coverage);
        $this->pay($coverage, [$invoice]);

        $this->rejected(fn () => $this->record($this->input($clinic, [$invoice], ['ioma' => '-5'])), 'ioma');
        $this->rejected(fn () => $this->record($this->input($clinic, [$invoice], ['private' => '1.234'])), 'private');

        $input = $this->input($clinic, [$invoice], ['ioma' => '100.50', 'private' => '25,25']);
        $settlement = $this->record($input);
        $this->assertSame('100.50', $settlement->liq_ioma_incluido);
        $this->assertSame('25.25', $settlement->liq_particulares_incluido);
        $this->assertSame('148.25', $settlement->liq_monto_entregado);

        Livewire::test(CommissionDirectory::class)
            ->call('show', $settlement->liq_id)
            ->assertSee('100,50')
            ->assertSee('25,25')
            ->assertSee('148,25');
    }

    public function test_manual_advance_and_balance_adjustment_require_reason_prevent_auto_compensation_and_preserve_atomicity(): void
    {
        [$clinic, $coverage, $user] = $this->fixture();
        $invoice = $this->invoice($clinic, $coverage);
        $otherClinic = Clinica::create(['cli_nombre' => 'Otra clínica especial', 'cli_porcentaje_comision' => '30', 'cli_es_propio' => false]);
        $voided = $this->invoice($clinic, $coverage);
        app(InvoiceService::class)->credit($voided->fac_id, ['point' => '1', 'number' => '9901', 'issued_on' => '2026-01-25', 'description' => 'NC especial'], (string) Str::uuid());

        $service = app(CommissionService::class);
        $baseInput = [
            'clinic_id' => $clinic->cli_id,
            'invoice_id' => $invoice->fac_id,
            'type' => 'anticipada',
            'date' => '2026-01-25',
            'amount' => '15.00',
            'ioma' => '10.00',
            'private' => '5.00',
            'reference' => 'HOJA-ANT-1',
            'reason' => 'Adelanto acordado por demora de obra social',
            'notes' => 'Observación especial',
        ];

        $this->rejected(fn () => $service->previewSpecial(array_replace($baseInput, ['reason' => 'abc'])), 'reason');
        $this->rejected(fn () => $service->previewSpecial(array_replace($baseInput, ['amount' => '0'])), 'amount');
        $this->rejected(fn () => $service->previewSpecial(array_replace($baseInput, ['clinic_id' => $otherClinic->cli_id])), 'invoice_id');
        $this->rejected(fn () => $service->previewSpecial(array_replace($baseInput, ['invoice_id' => $voided->fac_id])), 'invoice_id');
        $this->rejected(fn () => $service->previewSpecial(array_replace($baseInput, ['date' => '2026-01-19'])), 'date');
        $this->rejected(fn () => $service->previewSpecial(array_replace($baseInput, ['date' => '2099-01-01'])), 'date');

        $token = (string) Str::uuid();
        $preview = $service->previewSpecial($baseInput);
        $this->assertSame('30.00', $preview['total']);
        $this->rejected(fn () => $service->registerSpecial($baseInput, $preview['version'], $token, false), 'confirmed');

        $settlement = $service->registerSpecial($baseInput, $preview['version'], $token, true);
        $this->assertSame('30.00', $settlement->liq_monto_entregado);
        $this->assertSame('10.00', $settlement->liq_ioma_incluido);
        $this->assertSame('5.00', $settlement->liq_particulares_incluido);
        $detail = $settlement->detalles()->firstOrFail();
        $this->assertSame('anticipada', $detail->com_tipo);
        $this->assertNull($detail->com_base_neta);
        $this->assertSame('Adelanto acordado por demora de obra social', $detail->com_contexto['reason']);

        // Idempotencia con mismo token y actor; rechaza otro actor u otra entrada.
        $audits = AuditoriaLog::count();
        $this->assertSame($settlement->liq_id, $service->registerSpecial($baseInput, $preview['version'], $token, true)->liq_id);
        $this->assertSame($audits, AuditoriaLog::count());
        $this->rejected(fn () => $service->registerSpecial(array_replace($baseInput, ['notes' => 'Otra nota']), $preview['version'], $token, true), 'record');

        // Ajuste de saldo con importe 0.00 (absorción de saldo previo) es válido con motivo.
        $adjInput = array_replace($baseInput, [
            'type' => 'ajuste_saldo',
            'amount' => '0.00',
            'ioma' => '0.00',
            'private' => '0.00',
            'reason' => 'Absorción manual de saldo a favor de período anterior',
        ]);
        $adjPreview = $service->previewSpecial($adjInput);
        $adjSettlement = $service->registerSpecial($adjInput, $adjPreview['version'], (string) Str::uuid(), true);
        $this->assertSame('ajuste_saldo', $adjSettlement->detalles()->firstOrFail()->com_tipo);
        $this->assertSame('0.00', $adjSettlement->liq_monto_entregado);

        // No compensa automáticamente: si luego se cobra la FC, sigue exigiendo revisión humana antes de liquidar normal.
        $this->pay($coverage, [$invoice]);
        $this->rejected(fn () => $this->record($this->input($clinic, [$invoice])), 'record');

        // Rollback ante fallo de auditoría en registro especial.
        $beforeCount = LiquidacionClinica::count();
        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new \RuntimeException('Fallo QA especial'));
        try {
            $p2 = $service->previewSpecial($baseInput);
            $service->registerSpecial($baseInput, $p2['version'], (string) Str::uuid(), true);
            $this->fail('Debe revertir transacción especial');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo QA especial', $error->getMessage());
        }
        $this->assertSame($beforeCount, LiquidacionClinica::count());
    }

    public function test_livewire_special_movement_flow_locks_properties_and_blocks_professional(): void
    {
        [$clinic, $coverage, $user] = $this->fixture();
        $invoice = $this->invoice($clinic, $coverage);

        $component = Livewire::test(CommissionDirectory::class)
            ->call('createSpecial')
            ->set('special.clinic_id', (string) $clinic->cli_id)
            ->set('special.type', 'anticipada')
            ->set('special.invoice_id', (string) $invoice->fac_id)
            ->set('special.date', '2026-01-25')
            ->set('special.amount', '18.50')
            ->set('special.ioma', '1.50')
            ->set('special.reason', 'Anticipo acordado con la clínica')
            ->call('reviewSpecial')
            ->assertHasNoErrors()
            ->assertSet('specialReview.total', '20.00')
            ->call('saveSpecial')
            ->assertHasErrors('special.confirmed')
            ->set('specialConfirmed', true)
            ->call('saveSpecial')
            ->assertHasNoErrors()
            ->assertSee('Anticipo acordado con la clínica')
            ->assertSee('Anticipada');

        $this->assertSame(1, LiquidacionClinica::count());

        foreach (['specialToken' => (string) Str::uuid(), 'specialReview' => ['version' => 'falso']] as $property => $value) {
            try {
                Livewire::test(CommissionDirectory::class)->call('createSpecial')->set($property, $value);
                $this->fail('Debe bloquear '.$property);
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertSame(1, LiquidacionClinica::count());
            }
        }

        $user->update(['usu_rol' => 'profesional']);
        Livewire::test(CommissionDirectory::class)->assertDontSee('Anticipo / ajuste')->call('createSpecial')->assertForbidden();
        Livewire::test(CommissionDirectory::class)->call('reviewSpecial')->assertForbidden();
        Livewire::test(CommissionDirectory::class)->call('saveSpecial')->assertForbidden();
    }

    public function test_pending_summary_by_clinic_transfer_filter_and_exact_prefill(): void
    {
        [$clinic, $coverage] = $this->fixture('25');
        $unpaid = $this->invoice($clinic, $coverage, null, '2026-01');
        $paid1 = $this->invoice($clinic, $coverage, null, '2026-02');
        $paid2 = $this->invoice($clinic, $coverage, null, '2026-03');

        $bank1 = $this->pay($coverage, [$paid1], ['op' => 'OP-TRANSF-01', 'gross' => '100.30', 'withheld' => '0.00', 'net' => '100.30']);
        $bank2 = $this->pay($coverage, [$paid2], ['op' => 'OP-TRANSF-02', 'gross' => '100.30', 'withheld' => '10.30', 'net' => '90.00']);

        $summary = app(CommissionService::class)->pendingSummaryByClinic();
        $this->assertCount(1, $summary);
        $this->assertSame($clinic->cli_id, $summary[0]['clinic_id']);
        $this->assertSame(2, $summary[0]['count']);
        $this->assertSame(2, $summary[0]['banks_count']);
        $this->assertSame('200.60', $summary[0]['gross_total']);
        // 25% de 100.30 = 25.08 (HALF_UP) + 25% de 90.00 = 22.50 => 47.58
        $this->assertSame('47.58', $summary[0]['estimated_commission']);

        Livewire::test(CommissionDirectory::class)
            ->assertSee('Pendiente')
            ->assertSee('Rendir esta clínica')
            ->call('createForClinic', $clinic->cli_id)
            ->assertSet('draft.clinic_id', (string) $clinic->cli_id)
            ->assertSee('OP-TRANSF-01')
            ->assertSee('OP-TRANSF-02')
            ->assertDontSee($unpaid->identificacion)
            ->set('pendingBankId', (string) $bank1->cob_id)
            ->assertSee($paid1->identificacion)
            ->assertDontSee($paid2->identificacion)
            ->set('pendingBankId', '')
            ->call('addInvoice', $paid1->fac_id)
            ->assertSet('entries.'.$paid1->fac_id.'.net_base', '100.30')
            ->assertSet('entries.'.$paid1->fac_id.'.amount', '25.08')
            ->call('addInvoice', $paid2->fac_id)
            ->assertSet('entries.'.$paid2->fac_id.'.net_base', '90.00')
            ->assertSet('entries.'.$paid2->fac_id.'.amount', '22.50');
    }
}
