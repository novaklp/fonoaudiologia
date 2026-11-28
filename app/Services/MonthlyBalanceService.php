<?php

namespace App\Services;

use App\Models\Clinica;
use App\Models\CobroBancario;
use App\Models\Factura;
use App\Models\ObraSocial;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MonthlyBalanceService
{
    private const ACTIVE_STATES = ['emitida', 'presentada', 'observada', 'aprobada', 'cobrada'];

    private const PENDING_STATES = ['emitida', 'presentada', 'observada', 'aprobada'];

    public static function authorize(): void
    {
        foreach ([Factura::class, CobroBancario::class] as $model) {
            Gate::authorize('viewAny', $model);
        }
    }

    public function snapshot(array $input): array
    {
        self::authorize();
        $filters = array_replace(['from' => '', 'to' => '', 'coverage' => '', 'clinic' => ''], array_intersect_key($input, array_flip(['from', 'to', 'coverage', 'clinic'])));
        $filters = Validator::make($filters, [
            'from' => ['nullable', 'regex:/^[0-9]{4}-(0[1-9]|1[0-2])$/D'],
            'to' => ['nullable', 'regex:/^[0-9]{4}-(0[1-9]|1[0-2])$/D'],
            'coverage' => 'nullable|integer|exists:obras_sociales,os_id',
            'clinic' => 'nullable|integer|exists:clinicas,cli_id',
        ], [
            'from.regex' => 'El período desde debe tener el formato AAAA-MM.',
            'to.regex' => 'El período hasta debe tener el formato AAAA-MM.',
        ], ['from' => 'período desde', 'to' => 'período hasta', 'coverage' => 'obra social', 'clinic' => 'clínica'])->validate();
        $filters = array_map(fn ($value) => trim((string) ($value ?? '')), $filters);
        if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['to'] < $filters['from']) {
            throw ValidationException::withMessages(['to' => 'El período hasta debe ser igual o posterior al período desde.']);
        }

        return DB::transaction(function () use ($filters) {
            $invoices = Factura::with('imputaciones')
                ->where('fac_tipo', 'FC')
                ->whereIn('fac_estado', self::ACTIVE_STATES)
                ->whereNull('fac_reemplazada_por_id')
                ->when($filters['from'] !== '', fn ($q) => $q->where('fac_periodo', '>=', $filters['from']))
                ->when($filters['to'] !== '', fn ($q) => $q->where('fac_periodo', '<=', $filters['to']))
                ->when($filters['coverage'] !== '', fn ($q) => $q->where('fac_os_id', $filters['coverage']))
                ->when($filters['clinic'] !== '', fn ($q) => $q->where('fac_cli_id', $filters['clinic']))
                ->orderByDesc('fac_periodo')
                ->orderBy('fac_id')
                ->get();

            $moneyKeys = [
                'amb_collected', 'amb_pending', 'amb_total',
                'inst_collected', 'inst_pending', 'inst_total',
                'total_collected', 'total_pending', 'total_invoiced',
            ];
            $countKeys = ['amb_count', 'inst_count', 'total_count', 'observed_count', 'collected_count', 'pending_count'];

            $totalsMoney = array_fill_keys($moneyKeys, BigInteger::zero());
            $totalsCounts = array_fill_keys($countKeys, 0);

            $rows = $invoices->groupBy('fac_periodo')->map(function ($group, $period) use ($moneyKeys, $countKeys, &$totalsMoney, &$totalsCounts) {
                $money = array_fill_keys($moneyKeys, BigInteger::zero());
                $counts = array_fill_keys($countKeys, 0);

                foreach ($group as $invoice) {
                    $gross = ExactDecimal::minor($invoice->fac_importe_bruto);
                    $allocated = 0;
                    foreach ($invoice->imputaciones as $allocation) {
                        $allocated += ExactDecimal::minor($allocation->imp_monto_asignado);
                    }
                    $collected = min($gross, $allocated);
                    $pending = in_array($invoice->fac_estado, self::PENDING_STATES, true) ? max(0, $gross - $collected) : 0;
                    $invoiced = $collected + $pending;
                    $prefix = $invoice->fac_es_institucional ? 'inst_' : 'amb_';

                    $money[$prefix.'collected'] = $money[$prefix.'collected']->plus($collected);
                    $money[$prefix.'pending'] = $money[$prefix.'pending']->plus($pending);
                    $money[$prefix.'total'] = $money[$prefix.'total']->plus($invoiced);

                    $money['total_collected'] = $money['total_collected']->plus($collected);
                    $money['total_pending'] = $money['total_pending']->plus($pending);
                    $money['total_invoiced'] = $money['total_invoiced']->plus($invoiced);

                    $counts[$prefix.'count']++;
                    $counts['total_count']++;
                    if ($invoice->fac_estado === 'observada') {
                        $counts['observed_count']++;
                    }
                    if ($pending > 0) {
                        $counts['pending_count']++;
                    } else {
                        $counts['collected_count']++;
                    }
                }

                foreach ($moneyKeys as $key) {
                    $totalsMoney[$key] = $totalsMoney[$key]->plus($money[$key]);
                    $money[$key] = (string) $money[$key];
                }
                foreach ($countKeys as $key) {
                    $totalsCounts[$key] += $counts[$key];
                }

                return array_merge(['period' => $period], $money, $counts);
            })->values();

            $totals = array_merge(
                ['periods_count' => $rows->count()],
                array_map(fn ($value) => (string) $value, $totalsMoney),
                $totalsCounts
            );

            $filterLabels = [
                'coverage' => $filters['coverage'] !== '' ? ObraSocial::findOrFail($filters['coverage'])->os_nombre.' (catálogo actual)' : 'Todas',
                'clinic' => $filters['clinic'] !== '' ? Clinica::findOrFail($filters['clinic'])->cli_nombre.' (catálogo actual)' : 'Todas',
            ];

            return compact('filters', 'filterLabels', 'rows', 'totals');
        });
    }
}
