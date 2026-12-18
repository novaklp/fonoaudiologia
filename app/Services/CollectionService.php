<?php

namespace App\Services;

use App\Models\CobroBancario;
use App\Models\CobroImputacion;
use App\Models\ComisionDetalle;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\ReciboCobro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CollectionService
{
    public static function decimal(int $minor): string
    {
        if ($minor < 0) {
            throw new \LogicException('Saldo negativo inconsistente.');
        }

        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    private function lock(): void
    {
        if (! DB::table('configuraciones')->where('cfg_clave', 'cobros_mutex')->lockForUpdate()->first()) {
            throw new \RuntimeException('Falta el bloqueo interno de cobros. Revisá las migraciones.');
        }
    }

    private function token(string $token): void
    {
        Validator::make(['token' => $token], ['token' => 'required|uuid'])->validate();
    }

    public function register(array $input, string $token): CobroBancario
    {
        Gate::authorize('create', CobroBancario::class);
        $this->token($token);
        $keys = ['coverage_id', 'bank', 'accredited_at', 'op', 'reference', 'issuer', 'gross', 'withheld', 'net', 'notes'];
        $input = array_intersect_key($input, array_flip($keys));
        foreach ($input as &$v) {
            if (is_string($v)) {
                $v = trim($v);
            }
        }unset($v);
        $data = Validator::make($input, [
            'coverage_id' => 'required|integer|exists:obras_sociales,os_id', 'bank' => 'required|string|max:255',
            'accredited_at' => 'required|date_format:Y-m-d\TH:i', 'op' => 'required|string|max:255', 'reference' => 'nullable|string|max:255', 'issuer' => 'nullable|string|max:255',
            'gross' => 'required|string', 'withheld' => 'required|string', 'net' => 'required|string', 'notes' => 'nullable|string|max:5000',
        ], [], ['coverage_id' => 'obra social', 'bank' => 'banco', 'accredited_at' => 'fecha y hora de acreditación', 'op' => 'referencia bancaria / OP', 'issuer' => 'emisor del extracto', 'gross' => 'bruto', 'withheld' => 'retenciones', 'net' => 'neto'])->validate();
        foreach (['reference', 'issuer', 'notes'] as $key) {
            $data[$key] = $data[$key] ?? '';
        }
        $data['coverage_id'] = (int) $data['coverage_id'];
        foreach (['gross', 'withheld', 'net'] as $key) {
            $data[$key] = ExactDecimal::canonical($data[$key]);
            if ($data[$key] === null) {
                throw ValidationException::withMessages([$key => 'Ingresá un importe válido de hasta dos decimales, sin separadores de miles.']);
            }
        }
        if (ExactDecimal::minor($data['gross']) === 0) {
            throw ValidationException::withMessages(['gross' => 'El importe bruto debe ser mayor que cero.']);
        }
        if (ExactDecimal::minor($data['gross']) !== ExactDecimal::minor($data['net']) + ExactDecimal::minor($data['withheld'])) {
            throw ValidationException::withMessages(['gross' => 'El bruto debe coincidir exactamente con neto más retenciones. No se ajustan diferencias automáticamente.']);
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['accredited_at'], config('consultorio.timezone'));
        if ($date->format('Y-m-d\TH:i') !== $data['accredited_at'] || $date->isFuture()) {
            throw ValidationException::withMessages(['accredited_at' => 'Indicá una acreditación real, que no sea futura.']);
        }
        ksort($data);

        return DB::transaction(function () use ($data, $token, $date) {
            $this->lock();
            $existing = CobroBancario::where('cob_carga_id', $token)->first();
            if ($existing) {
                $saved = $existing->cob_contexto['entrada'] ?? [];
                ksort($saved); // MySQL JSON normalizes object key order.
                if ($existing->cob_usu_id === Auth::id() && $saved === $data) {
                    return $existing;
                }
                throw ValidationException::withMessages(['record' => 'Esta solicitud ya fue usada con otros datos. Abrí una nueva carga.']);
            }
            $os = ObraSocial::lockForUpdate()->findOrFail($data['coverage_id']);
            // An OP may cover several bank entries. Warn, do not invent a global OP uniqueness rule.
            $similar = CobroBancario::where('cob_os_id', $os->os_id)->where('cob_banco', $data['bank'])->where('cob_op_numero', $data['op'])->exists();
            $row = CobroBancario::create(['cob_os_id' => $os->os_id, 'cob_banco' => $data['bank'], 'cob_fecha_acreditacion' => $date->toDateString(), 'cob_acreditado_at' => $date->utc(), 'cob_op_numero' => $data['op'], 'cob_referencia_lote' => $data['reference'] ?: null,
                'cob_importe_bruto_liquidado' => $data['gross'], 'cob_retenciones' => $data['withheld'], 'cob_importe_neto_acreditado' => $data['net'], 'cob_observaciones' => $data['notes'] ?: null, 'cob_carga_id' => $token, 'cob_usu_id' => Auth::id(),
                'cob_contexto' => ['entrada' => $data, 'obra_social' => $os->os_nombre, 'cuit' => $os->os_cuit, 'emisor_extracto' => $data['issuer'] ?: null, 'requiere_recibo' => $os->os_requiere_recibo, 'plazo_recibo_horas' => $os->os_plazo_recibo_horas, 'recibo_canal' => $os->os_recibo_canal, 'recibo_destino' => $os->os_recibo_destino, 'recibo_instrucciones' => $os->os_recibo_instrucciones, 'advertencias' => $similar ? ['Existe otra acreditación con la misma obra social, banco y OP. Revisar posible duplicado.'] : []]]);
            app(AuditService::class)->record($row, 'registro_cobro');

            return $row;
        }, 3);
    }

    public function allocate(int $id, array $input, string $token): CobroBancario
    {
        Gate::authorize('create', CobroBancario::class);
        $this->token($token);
        $data = Validator::make(['items' => $input], ['items' => 'required|array|min:1|max:100', 'items.*' => 'array:invoice_id,amount', 'items.*.invoice_id' => 'required|integer|distinct', 'items.*.amount' => 'sometimes|required|string'], [], ['items' => 'selección de facturas', 'items.*.invoice_id' => 'factura seleccionada', 'items.*.amount' => 'importe del comprobante'])->validate()['items'];
        foreach ($data as $key => &$item) {
            $item['invoice_id'] = (int) $item['invoice_id'];
            $item['amount'] = array_key_exists('amount', $item) ? ExactDecimal::canonical($item['amount']) : null;
            if (array_key_exists('amount', $input[$key]) && ($item['amount'] === null || ExactDecimal::minor($item['amount']) === 0)) {
                throw ValidationException::withMessages(['items.'.$key.'.amount' => 'Indicá un importe positivo, sin redondeo ni separadores de miles.']);
            }
        }unset($item);
        usort($data, fn ($a, $b) => $a['invoice_id'] <=> $b['invoice_id']);

        return DB::transaction(function () use ($id, $data, $token) {
            $this->lock();
            $bank = CobroBancario::lockForUpdate()->findOrFail($id);
            $existing = CobroImputacion::where('imp_carga_id', $token)->orderBy('imp_fac_id')->get();
            if ($existing->isNotEmpty()) {
                $same = $existing->count() === count($data);
                foreach ($existing as $key => $row) {
                    $same = $same && $row->imp_cob_id === $id && $row->imp_usu_id === Auth::id() && $row->imp_fac_id === ($data[$key]['invoice_id'] ?? null) && (($data[$key]['amount'] ?? null) === null || $row->imp_monto_asignado === $data[$key]['amount']);
                }
                if ($same) {
                    return $bank;
                }
                throw ValidationException::withMessages(['record' => 'La solicitud de imputación ya fue utilizada. Volvé a abrir el detalle.']);
            }
            $invoices = Factura::whereIn('fac_id', array_column($data, 'invoice_id'))->orderBy('fac_id')->lockForUpdate()->get()->keyBy('fac_id');
            $available = ExactDecimal::minor($bank->cob_importe_bruto_liquidado) - ExactDecimal::minor((string) $bank->imputaciones()->sum('imp_monto_asignado'));
            // Validate every selected invoice before writing any allocation.
            $sum = 0;
            foreach ($data as &$item) {
                $invoice = $invoices->get($item['invoice_id']);
                if (! $invoice || $invoice->fac_tipo !== 'FC' || ! in_array($invoice->fac_estado, ['emitida', 'presentada', 'observada', 'aprobada'], true) || $invoice->fac_reemplazada_por_id || $invoice->fac_os_id !== $bank->cob_os_id) {
                    throw ValidationException::withMessages(['record' => 'Seleccioná facturas exigibles de la misma obra social. No se admiten NC, anuladas, reemplazadas o ya cobradas.']);
                }
                $previous = ExactDecimal::minor((string) $invoice->imputaciones()->sum('imp_monto_asignado'));
                if ($previous !== 0) {
                    throw ValidationException::withMessages(['record' => 'La factura '.$invoice->identificacion.' tiene pagos anteriores. Requiere revisión; no se completan pagos parciales automáticamente.']);
                }
                if ($item['amount'] !== null && $item['amount'] !== $invoice->fac_importe_bruto) {
                    throw ValidationException::withMessages(['record' => 'Cada factura debe cobrarse por su importe completo. No se permiten pagos parciales ni importes superiores al comprobante.']);
                }
                $item['amount'] = $invoice->fac_importe_bruto;
                $sum += ExactDecimal::minor($item['amount']);
            }
            unset($item);
            if ($sum > $available) {
                throw ValidationException::withMessages(['record' => 'El saldo disponible de esta acreditación no alcanza para las facturas completas seleccionadas. Quitá facturas de la selección; no se dividen sus importes.']);
            }
            foreach ($data as $item) {
                $invoice = $invoices->get($item['invoice_id']);
                $previous = 0;
                $paid = ExactDecimal::minor($item['amount']);
                $before = $invoice->getAttributes();
                $context = ['comprobante' => $invoice->identificacion, 'paciente' => $invoice->fac_contexto['paciente'] ?? 'Institucional', 'obra_social' => $invoice->fac_contexto['obra_social'] ?? $bank->cob_contexto['obra_social'] ?? $bank->os->os_nombre, 'periodo' => $invoice->fac_periodo, 'banco' => $bank->cob_banco, 'op' => $bank->cob_op_numero, 'lote' => $bank->cob_referencia_lote, 'cobrado' => self::decimal($paid), 'saldo' => self::decimal(ExactDecimal::minor($invoice->fac_importe_bruto) - $paid)];
                $allocation = CobroImputacion::create(['imp_cob_id' => $id, 'imp_fac_id' => $invoice->fac_id, 'imp_monto_asignado' => $item['amount'], 'imp_carga_id' => $token, 'imp_usu_id' => Auth::id(), 'imp_contexto' => $context]);
                if ($paid === ExactDecimal::minor($invoice->fac_importe_bruto)) {
                    $invoice->fac_estado = 'cobrada';
                    $invoice->save();
                }
                app(ReceiptTaskService::class)->forAllocation($allocation);
                app(AuditService::class)->record($allocation, 'imputacion_cobro');
                app(AuditService::class)->record($invoice, 'cobro_imputado', $before, ['antes' => ['cobrado' => self::decimal($previous), 'saldo' => self::decimal(ExactDecimal::minor($invoice->fac_importe_bruto) - $previous)], 'despues' => $context]);
            }
            app(AuditService::class)->record($bank, 'distribucion_cobro', $bank->getAttributes(), ['despues' => ['importe_distribuido' => self::decimal($sum), 'saldo_sin_imputar' => self::decimal($available - $sum)]]);

            return $bank;
        }, 3);
    }

    public static function allocationVersion(CobroBancario $bank, CobroImputacion $allocation, Factura $invoice, ?ReciboCobro $receipt): string
    {
        return hash('sha256', json_encode([
            (string) $bank->cob_id, (string) $bank->cob_updated_at?->toIso8601String(),
            (string) $allocation->imp_id, (string) $allocation->imp_monto_asignado,
            InvoiceService::version($invoice),
            $receipt ? ReceiptTrackingService::version($receipt) : 'sin-recibo',
        ], JSON_THROW_ON_ERROR));
    }

    public function deallocate(int $collectionId, int $allocationId, mixed $reason, mixed $confirmed, string $version): CobroBancario
    {
        Gate::authorize('create', CobroBancario::class);
        $data = Validator::make([
            'allocation_id' => $allocationId,
            'reason' => is_string($reason) ? trim($reason) : $reason,
            'confirmed' => $confirmed,
            'version' => $version,
        ], [
            'allocation_id' => 'required|integer|min:1',
            'reason' => 'required|string|min:5|max:3000',
            'confirmed' => 'accepted',
            'version' => 'required|string|size:64',
        ], ['confirmed.accepted' => 'Revisá la imputación y confirmá la desimputación.'], ['reason' => 'motivo', 'allocation_id' => 'imputación'])->validate();

        return DB::transaction(function () use ($collectionId, $data) {
            $this->lock();
            $bank = CobroBancario::lockForUpdate()->findOrFail($collectionId);
            $allocation = CobroImputacion::where('imp_cob_id', $collectionId)->lockForUpdate()->find($data['allocation_id']);
            if (! $allocation) {
                throw ValidationException::withMessages(['record' => 'La imputación ya no está disponible o fue revertida.']);
            }
            $invoice = Factura::lockForUpdate()->findOrFail($allocation->imp_fac_id);
            $receipt = ReciboCobro::where('rec_cob_id', $bank->cob_id)->where('rec_fac_id', $invoice->fac_id)->lockForUpdate()->first();
            if (! hash_equals(self::allocationVersion($bank, $allocation, $invoice, $receipt), $data['version'])) {
                throw ValidationException::withMessages(['record' => 'La imputación o su recibo cambiaron antes de confirmar. Volvé a abrir el detalle del cobro.']);
            }
            if (ComisionDetalle::where('com_imp_id', $allocation->imp_id)->exists() || ComisionDetalle::where('com_fac_id', $invoice->fac_id)->exists()) {
                throw ValidationException::withMessages(['record' => 'La factura ya tiene comisiones registradas. Requiere revisión previa antes de desimputar el cobro.']);
            }
            if ($receipt && (in_array($receipt->rec_estado, ['enviado', 'confirmado'], true) || $receipt->eventos()->exists() || $receipt->media()->exists())) {
                throw ValidationException::withMessages(['record' => 'El recibo asociado ya tiene envío, confirmación o archivos adjuntos. Requiere revisión previa antes de desimputar el cobro.']);
            }
            $allocatedMinor = ExactDecimal::minor($allocation->imp_monto_asignado);
            $previousPaid = ExactDecimal::minor((string) $invoice->imputaciones()->sum('imp_monto_asignado'));
            $remainingPaid = $previousPaid - $allocatedMinor;
            $bankAvailableBefore = ExactDecimal::minor($bank->cob_importe_bruto_liquidado) - ExactDecimal::minor((string) $bank->imputaciones()->sum('imp_monto_asignado'));
            $invoiceBefore = $invoice->getAttributes();
            $bankBefore = $bank->getAttributes();
            if ($receipt) {
                $receiptBefore = $receipt->getAttributes();
                app(AuditService::class)->record($receipt, 'tarea_recibo_anulada', $receiptBefore, ['despues' => ['motivo' => $data['reason'], 'comprobante' => $invoice->identificacion, 'op' => $bank->cob_op_numero]]);
                $receipt->delete();
            }
            $allocation->delete();
            if ($invoice->fac_estado === 'cobrada' && $remainingPaid < ExactDecimal::minor($invoice->fac_importe_bruto)) {
                $lastPresentation = $invoice->presentaciones()->orderByDesc('pre_fecha')->orderByDesc('pre_id')->first();
                $invoice->fac_estado = $lastPresentation
                    ? ['enviada' => 'presentada', 'recibida' => 'presentada', 'en_auditoria' => 'presentada', 'observada' => 'observada', 'aprobada' => 'aprobada'][$lastPresentation->pre_estado_portal]
                    : 'emitida';
                $invoice->save();
            }
            $invoiceGross = ExactDecimal::minor($invoice->fac_importe_bruto);
            app(AuditService::class)->record($invoice, 'desimputacion_cobro', $invoiceBefore, [
                'antes' => ['cobrado' => self::decimal($previousPaid), 'saldo' => self::decimal($invoiceGross - $previousPaid), 'op' => $bank->cob_op_numero],
                'despues' => ['comprobante' => $invoice->identificacion, 'op' => $bank->cob_op_numero, 'cobrado' => self::decimal($remainingPaid), 'saldo' => self::decimal($invoiceGross - $remainingPaid), 'motivo' => $data['reason']],
            ]);
            app(AuditService::class)->record($bank, 'anulacion_imputacion', $bankBefore, [
                'despues' => ['comprobante' => $invoice->identificacion, 'importe_desimputado' => self::decimal($allocatedMinor), 'saldo_sin_imputar' => self::decimal($bankAvailableBefore + $allocatedMinor), 'motivo' => $data['reason']],
            ]);

            return $bank->fresh();
        }, 3);
    }
}
