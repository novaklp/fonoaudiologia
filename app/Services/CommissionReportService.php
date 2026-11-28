<?php

namespace App\Services;

use App\Models\Clinica;
use App\Models\CobroBancario;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class CommissionReportService
{
    public static function authorize(): void
    {
        foreach ([LiquidacionClinica::class, Factura::class, CobroBancario::class] as $model) {
            Gate::authorize('viewAny', $model);
        }
    }

    public function snapshot(array $input): array
    {
        self::authorize();
        $filters = array_replace(['clinic' => '', 'from' => '', 'to' => ''], array_intersect_key($input, array_flip(['clinic', 'from', 'to'])));
        $filters = Validator::make($filters, [
            'clinic' => 'nullable|integer|exists:clinicas,cli_id',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d'.(! empty($filters['from']) ? '|after_or_equal:from' : ''),
        ], [], ['clinic' => 'clínica', 'from' => 'rendición desde', 'to' => 'rendición hasta'])->validate();
        $filters = array_map(fn ($value) => (string) ($value ?? ''), $filters);

        return DB::transaction(function () use ($filters) {
            $clinics = Clinica::query()
                ->when($filters['clinic'] !== '', fn ($q) => $q->where('cli_id', $filters['clinic']))
                ->orderBy('cli_nombre')
                ->get();

            $settlementsByClinic = LiquidacionClinica::with(['detalles.fac'])
                ->when($filters['clinic'] !== '', fn ($q) => $q->where('liq_cli_id', $filters['clinic']))
                ->when($filters['from'] !== '', fn ($q) => $q->where('liq_fecha_rendicion', '>=', $filters['from']))
                ->when($filters['to'] !== '', fn ($q) => $q->where('liq_fecha_rendicion', '<', CarbonImmutable::createFromFormat('!Y-m-d', $filters['to'])->addDay()->format('Y-m-d')))
                ->orderByDesc('liq_fecha_rendicion')
                ->orderByDesc('liq_id')
                ->get()
                ->groupBy('liq_cli_id');

            $commissionService = app(CommissionService::class);

            $totals = [
                'clinics_count' => 0,
                'settlements_count' => 0,
                'paid_items_count' => 0,
                'paid_total' => BigInteger::zero(),
                'pending_count' => 0,
                'pending_gross' => BigInteger::zero(),
                'pending_with_issue' => 0,
            ];

            $groups = collect();

            foreach ($clinics as $clinic) {
                $clinicSettlements = $settlementsByClinic->get($clinic->cli_id, collect());
                $pendingInvoices = $commissionService->pendingQuery($clinic->cli_id)
                    ->orderBy('fac_periodo')
                    ->orderBy('fac_id')
                    ->get();

                if ($filters['clinic'] === '' && $clinicSettlements->isEmpty() && $pendingInvoices->isEmpty()) {
                    continue;
                }

                $clinicPaid = BigInteger::zero();
                $clinicPaidItems = 0;
                $settlements = $clinicSettlements->map(function ($settlement) use (&$clinicPaid, &$clinicPaidItems) {
                    $paid = BigInteger::of(ExactDecimal::minor($settlement->liq_monto_entregado));
                    $clinicPaid = $clinicPaid->plus($paid);

                    $details = $settlement->detalles->sortBy('com_id')->map(function ($detail) {
                        $invoice = $detail->fac;
                        $typeLabels = ['normal' => 'Normal', 'anticipada' => 'Anticipada', 'ajuste_saldo' => 'Ajuste de saldo'];

                        return [
                            'id' => $detail->com_id,
                            'invoice_id' => $detail->com_fac_id,
                            'invoice' => $invoice?->identificacion ?? ('FC #'.$detail->com_fac_id),
                            'patient' => $detail->com_contexto['paciente'] ?? $invoice?->fac_contexto['paciente'] ?? 'Institucional / sin contexto',
                            'period' => $detail->com_periodo,
                            'type' => $typeLabels[$detail->com_tipo] ?? $detail->com_tipo,
                            'normal' => $detail->com_tipo === 'normal',
                            'base' => $detail->com_base_neta,
                            'percentage' => $detail->com_porcentaje,
                            'paid' => (string) ExactDecimal::minor($detail->com_monto_pagado),
                        ];
                    })->values();

                    $clinicPaidItems += $details->count();
                    $ioma = ExactDecimal::minor($settlement->liq_ioma_incluido);
                    $private = ExactDecimal::minor($settlement->liq_particulares_incluido);

                    return [
                        'id' => $settlement->liq_id,
                        'date' => $settlement->liq_fecha_rendicion->format('d/m/Y'),
                        'reference' => $settlement->liq_referencia_hoja,
                        'clinic_snapshot' => $settlement->liq_contexto['sede'] ?? null,
                        'paid' => (string) $paid,
                        'ioma' => $ioma > 0 ? (string) $ioma : null,
                        'private' => $private > 0 ? (string) $private : null,
                        'items' => $details,
                    ];
                })->values();

                $clinicPendingGross = BigInteger::zero();
                $clinicPendingIssues = 0;
                $pendingRows = $pendingInvoices->map(function ($invoice) use ($commissionService, &$clinicPendingGross, &$clinicPendingIssues) {
                    $row = $commissionService->candidate($invoice);
                    $gross = ExactDecimal::minor($invoice->fac_importe_bruto);
                    $clinicPendingGross = $clinicPendingGross->plus($gross);
                    if ($row['issue'] !== null) {
                        $clinicPendingIssues++;
                    }
                    $allocation = $invoice->imputaciones->count() === 1 ? $invoice->imputaciones->first() : null;
                    $bank = $allocation?->cob;

                    return [
                        'id' => $row['id'],
                        'invoice' => $row['invoice'],
                        'patient' => $row['patient'],
                        'coverage' => $invoice->fac_contexto['obra_social'] ?? 'Sin contexto histórico',
                        'period' => $row['period'],
                        'gross' => (string) $gross,
                        'percentage' => $row['percentage'],
                        'op' => $row['op'],
                        'bank_id' => $bank?->cob_id,
                        'accredited_on' => $bank?->cob_fecha_acreditacion->format('d/m/Y') ?? '',
                        'issue' => $row['issue'],
                    ];
                })->values();

                $totals['clinics_count']++;
                $totals['settlements_count'] += $settlements->count();
                $totals['paid_items_count'] += $clinicPaidItems;
                $totals['paid_total'] = $totals['paid_total']->plus($clinicPaid);
                $totals['pending_count'] += $pendingRows->count();
                $totals['pending_gross'] = $totals['pending_gross']->plus($clinicPendingGross);
                $totals['pending_with_issue'] += $clinicPendingIssues;

                $groups->push([
                    'id' => $clinic->cli_id,
                    'name' => $clinic->cli_nombre,
                    'catalog_percentage' => $clinic->cli_porcentaje_comision,
                    'is_own' => (bool) $clinic->cli_es_propio,
                    'settlements_count' => $settlements->count(),
                    'paid_items_count' => $clinicPaidItems,
                    'paid_total' => (string) $clinicPaid,
                    'pending_count' => $pendingRows->count(),
                    'pending_gross' => (string) $clinicPendingGross,
                    'pending_with_issue' => $clinicPendingIssues,
                    'settlements' => $settlements,
                    'pending' => $pendingRows,
                ]);
            }

            $totals['paid_total'] = (string) $totals['paid_total'];
            $totals['pending_gross'] = (string) $totals['pending_gross'];

            $clinicLabel = $filters['clinic'] !== '' ? ($clinics->first()?->cli_nombre ?? '').' (catálogo actual)' : 'Todas';

            return compact('filters', 'clinicLabel', 'groups', 'totals');
        });
    }
}
