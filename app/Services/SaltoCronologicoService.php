<?php

namespace App\Services;

use App\Models\Factura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Active financial warnings derived from preserved invoices and payment evidence. No writes. */
class SaltoCronologicoService
{
    private function validPeriod($query, string $column): void
    {
        $query->whereRaw("LENGTH($column) = 7 AND SUBSTR($column, 5, 1) = '-' AND SUBSTR($column, 6, 2) BETWEEN '01' AND '12'");
        foreach ([1, 2, 3, 4, 6, 7] as $position) {
            $query->whereRaw("SUBSTR($column, $position, 1) BETWEEN '0' AND '9'");
        }
    }

    public function query(): Builder
    {
        Gate::authorize('viewAny', Factura::class);
        // Integer cents avoid SQLite's floating SUM for decimal fractions; MySQL uses DECIMAL.
        // Each stored amount already has exactly two decimals. No business amount is rounded.
        $paid = '(SELECT COALESCE(SUM(ROUND(i.imp_monto_asignado * 100, 0)), 0) FROM cobro_imputaciones i WHERE i.imp_fac_id = facturas.fac_id)';
        $later = DB::table('facturas as posterior')
            ->select('posterior.fac_id')
            ->whereColumn('posterior.fac_pac_id', 'facturas.fac_pac_id')
            ->whereColumn('posterior.fac_periodo', '>', 'facturas.fac_periodo')
            ->where('posterior.fac_tipo', 'FC')->where('posterior.fac_estado', 'cobrada')
            ->where('posterior.fac_es_institucional', false)->whereNull('posterior.fac_reemplazada_por_id')
            ->where('posterior.fac_importe_bruto', '>', 0)
            ->whereRaw('(SELECT COALESCE(SUM(ROUND(j.imp_monto_asignado * 100, 0)), 0) FROM cobro_imputaciones j WHERE j.imp_fac_id = posterior.fac_id) = ROUND(posterior.fac_importe_bruto * 100, 0)');
        $this->validPeriod($later, 'posterior.fac_periodo');
        $query = Factura::query()->exigibles()->whereNotNull('fac_pac_id')->where('fac_es_institucional', false)
            ->where('fac_importe_bruto', '>', 0)->whereRaw("$paid < ROUND(fac_importe_bruto * 100, 0)")
            ->whereExists((clone $later)->selectRaw('1'))
            ->select('facturas.*')
            ->selectSub($later->orderByDesc('posterior.fac_periodo')->orderByDesc('posterior.fac_id')->limit(1), 'fac_alerta_posterior_id')
            ->selectRaw("$paid AS fac_alerta_pagado_centavos");
        $this->validPeriod($query, 'facturas.fac_periodo');

        return $query;
    }

    public function idsFor(array $invoiceIds): array
    {
        return $this->query()->whereKey($invoiceIds)->pluck('fac_id')->all();
    }
}
