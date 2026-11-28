<?php

namespace App\Services;

use App\Models\CobroBancario;
use App\Models\ComisionDetalle;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use App\Models\ObraSocial;
use App\Models\ReciboCobro;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class CollectionReportService
{
    public static function authorize(): void
    {
        foreach ([CobroBancario::class, Factura::class, LiquidacionClinica::class, ReciboCobro::class] as $model) {
            Gate::authorize('viewAny', $model);
        }
    }

    public function snapshot(array $input): array
    {
        self::authorize();
        $filters = array_replace(['from' => '', 'to' => '', 'coverage' => ''], array_intersect_key($input, array_flip(['from', 'to', 'coverage'])));
        $filters = Validator::make($filters, [
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d'.(! empty($filters['from']) ? '|after_or_equal:from' : ''),
            'coverage' => 'nullable|integer|exists:obras_sociales,os_id',
        ], [], ['from' => 'acreditación desde', 'to' => 'acreditación hasta', 'coverage' => 'obra social'])->validate();
        $filters = array_map(fn ($value) => (string) ($value ?? ''), $filters);

        return DB::transaction(function () use ($filters) {
            $banks = CobroBancario::with(['imputaciones.fac', 'recibos'])
                ->when($filters['from'] !== '', fn ($q) => $q->where('cob_fecha_acreditacion', '>=', $filters['from']))
                ->when($filters['to'] !== '', fn ($q) => $q->where('cob_fecha_acreditacion', '<', CarbonImmutable::createFromFormat('!Y-m-d', $filters['to'])->addDay()->format('Y-m-d')))
                ->when($filters['coverage'] !== '', fn ($q) => $q->where('cob_os_id', $filters['coverage']))
                ->orderByDesc('cob_fecha_acreditacion')->orderByDesc('cob_acreditado_at')->orderByDesc('cob_id')->get();
            $commissions = ComisionDetalle::with('liq')->whereIn('com_fac_id', $banks->flatMap(fn ($bank) => $bank->imputaciones->pluck('imp_fac_id'))->unique())->orderBy('com_id')->get();
            $byInvoice = $commissions->groupBy('com_fac_id');
            $totals = array_fill_keys(['gross', 'withheld', 'net', 'assigned', 'unassigned', 'commission'], BigInteger::zero());
            // A legacy invoice may have allocations in more than one bank: count each commission only once.
            foreach ($commissions->where('com_tipo', 'normal') as $commission) {
                $totals['commission'] = $totals['commission']->plus(ExactDecimal::minor($commission->com_monto_pagado));
            }
            $groups = $banks->map(function ($bank) use ($byInvoice, &$totals) {
                $assigned = BigInteger::zero();
                $rows = $bank->imputaciones->sortBy('imp_id')->map(function ($allocation) use ($bank, $byInvoice, &$assigned) {
                    $assigned = $assigned->plus(ExactDecimal::minor($allocation->imp_monto_asignado));
                    $invoice = $allocation->fac;
                    $details = $byInvoice->get($invoice->fac_id, collect())->map(fn ($commission) => [
                        'id' => $commission->com_id, 'settlement_id' => $commission->com_liq_id,
                        'type' => ['normal' => 'Normal', 'anticipada' => 'Anticipada', 'ajuste_saldo' => 'Ajuste de saldo'][$commission->com_tipo],
                        'normal' => $commission->com_tipo === 'normal', 'paid' => (string) ExactDecimal::minor($commission->com_monto_pagado),
                        'percentage' => $commission->com_porcentaje, 'base' => $commission->com_base_neta,
                        'date' => $commission->liq->liq_fecha_rendicion->format('d/m/Y'),
                        'allocation_match' => $commission->com_imp_id === $allocation->imp_id,
                    ])->values();
                    $receipt = $bank->recibos->firstWhere('rec_fac_id', $invoice->fac_id);
                    $required = $bank->cob_contexto['requiere_recibo'] ?? null;
                    $receiptState = $receipt ? ['sin_solicitud' => 'Pendiente de envío', 'solicitado' => 'Solicitado (histórico)', 'enviado' => 'Enviado', 'confirmado' => 'Confirmado'][$receipt->rec_estado]
                        : ($required === true ? 'Sin tarea registrada' : ($required === false ? 'No requerido según acreditación' : 'Requisito sin contexto histórico'));

                    return ['id' => $invoice->fac_id, 'invoice' => $allocation->imp_contexto['comprobante'] ?? $invoice->identificacion,
                        'patient' => $allocation->imp_contexto['paciente'] ?? $invoice->fac_contexto['paciente'] ?? 'Institucional / sin contexto',
                        'clinic' => $invoice->fac_contexto['sede'] ?? 'Sin contexto histórico', 'period' => $invoice->fac_periodo,
                        'invoice_state' => InvoiceService::STATES[$invoice->fac_estado], 'assigned' => (string) ExactDecimal::minor($allocation->imp_monto_asignado),
                        'commissions' => $details, 'has_normal' => $details->contains('normal', true), 'receipt_id' => $receipt?->rec_id, 'receipt_state' => $receiptState];
                })->values();
                $gross = BigInteger::of(ExactDecimal::minor($bank->cob_importe_bruto_liquidado));
                $values = ['gross' => $gross, 'withheld' => BigInteger::of(ExactDecimal::minor($bank->cob_retenciones)),
                    'net' => BigInteger::of(ExactDecimal::minor($bank->cob_importe_neto_acreditado)), 'assigned' => $assigned, 'unassigned' => $gross->minus($assigned)];
                foreach ($values as $key => $value) {
                    $totals[$key] = $totals[$key]->plus($value);
                }

                return ['id' => $bank->cob_id, 'date' => $bank->cob_fecha_acreditacion->format('d/m/Y'), 'op' => $bank->cob_op_numero,
                    'lot' => $bank->cob_referencia_lote, 'bank' => $bank->cob_banco, 'coverage' => $bank->cob_contexto['obra_social'] ?? 'Sin contexto histórico',
                    'amounts' => array_map(fn ($value) => (string) $value, $values), 'rows' => $rows];
            });
            $totals = array_map(fn ($value) => (string) $value, $totals);
            $totals['count'] = $groups->count();
            $coverageLabel = $filters['coverage'] !== '' ? ObraSocial::findOrFail($filters['coverage'])->os_nombre.' (catálogo actual)' : 'Todas';

            return compact('filters', 'coverageLabel', 'groups', 'totals');
        });
    }
}
