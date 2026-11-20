<?php

namespace App\Services;

use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class PortfolioService
{
    public static function displayCents(string|int $value): string
    {
        $value = BigInteger::of($value);
        if ($value->isNegative()) {
            throw new \LogicException('Saldo de cartera negativo.');
        }
        [$whole, $fraction] = $value->quotientAndRemainder(100);

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', (string) $whole).','.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);
    }

    /** Escape first-class text chunks; explicit breaks keep long PDF cells inside their column. */
    public static function pdfText(?string $text, int $chunkSize = 18): string
    {
        return implode('', array_map(fn ($part) => implode('<br>', array_map(fn ($chunk) => e($chunk), mb_str_split($part, $chunkSize))), preg_split('/(\s+)/u', $text ?? '', -1, PREG_SPLIT_DELIM_CAPTURE)));
    }

    public function snapshot(array $input): array
    {
        Gate::authorize('viewAny', Factura::class);
        $filters = array_replace(['search' => '', 'period' => '', 'patient' => '', 'coverage' => ''], array_intersect_key($input, array_flip(['search', 'period', 'patient', 'coverage'])));
        $filters = Validator::make($filters, [
            'search' => 'nullable|string|max:150', 'period' => ['nullable', 'regex:/^[0-9]{4}-(0[1-9]|1[0-2])$/D'],
            'patient' => ['nullable', 'regex:/^(institutional|[1-9][0-9]*)$/D'], 'coverage' => 'nullable|integer|exists:obras_sociales,os_id',
        ], [], ['period' => 'período', 'patient' => 'paciente', 'coverage' => 'obra social', 'search' => 'búsqueda'])->validate();
        foreach ($filters as &$filter) {
            $filter = trim((string) $filter);
        } unset($filter);

        return DB::transaction(function () use ($filters) {
            $paid = '(SELECT COALESCE(SUM(ROUND(i.imp_monto_asignado * 100, 0)), 0) FROM cobro_imputaciones i WHERE i.imp_fac_id = facturas.fac_id)';
            $query = Factura::query()->exigibles()->whereRaw("$paid < ROUND(fac_importe_bruto * 100, 0)")
                ->when($filters['search'] !== '', function ($query) use ($filters) {
                    $term = '%'.$filters['search'].'%';
                    $query->where(fn ($q) => $q->where('fac_numero', 'like', $term)->orWhere('fac_contexto->paciente', 'like', $term)->orWhere('fac_contexto->dni', 'like', $term)->orWhere('fac_contexto->obra_social', 'like', $term));
                })
                ->when($filters['period'] !== '', fn ($q) => $q->where('fac_periodo', $filters['period']))
                ->when($filters['coverage'] !== '', fn ($q) => $q->where('fac_os_id', $filters['coverage']))
                ->when($filters['patient'] === 'institutional', fn ($q) => $q->where('fac_es_institucional', true))
                ->when($filters['patient'] !== '' && $filters['patient'] !== 'institutional', fn ($q) => $q->where('fac_pac_id', $filters['patient'])->where('fac_es_institucional', false));
            // One invoice result set drives both all-results totals and screen pagination/PDF.
            $invoices = $query->select(['fac_id', 'fac_pac_id', 'fac_os_id', 'fac_cli_id', 'fac_es_institucional', 'fac_tipo', 'fac_punto_venta', 'fac_numero', 'fac_periodo', 'fac_estado', 'fac_importe_bruto',
                'fac_contexto'])
                ->selectRaw("$paid AS cartera_pagado_centavos")->orderBy('fac_pac_id')->orderBy('fac_cli_id')->orderBy('fac_os_id')->orderBy('fac_periodo')->orderBy('fac_id')->get();
            $gapIds = app(SaltoCronologicoService::class)->idsFor($invoices->modelKeys());
            $coverages = ObraSocial::whereIn('os_id', $invoices->pluck('fac_os_id')->unique()->all())->get()->keyBy('os_id');
            $totals = ['count' => $invoices->count(), 'amount' => BigInteger::zero(), 'paid' => BigInteger::zero(), 'balance' => BigInteger::zero()];
            $rows = $invoices->map(function ($invoice) use (&$totals, $gapIds, $coverages) {
                $context = $invoice->fac_contexto ?? [];
                $amount = ExactDecimal::minor($invoice->fac_importe_bruto);
                $paid = (int) $invoice->cartera_pagado_centavos;
                $balance = $amount - $paid;
                $totals['amount'] = $totals['amount']->plus($amount);
                $totals['paid'] = $totals['paid']->plus($paid);
                $totals['balance'] = $totals['balance']->plus($balance);
                $coverage = $coverages->get($invoice->fac_os_id);
                $portal = $coverage?->os_portal_url;
                if (! is_string($portal) || ! filter_var($portal, FILTER_VALIDATE_URL) || ! in_array(strtolower(parse_url($portal, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true)) {
                    $portal = null;
                }
                $email = $coverage?->os_email_facturacion;
                if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $email = null;
                }
                $institutional = (bool) $invoice->fac_es_institucional;
                $name = $institutional ? 'Institucional · '.(($context['sede'] ?? null) ?? 'Sede sin contexto') : (($context['paciente'] ?? null) ?? 'Paciente sin contexto conservado');

                return ['id' => $invoice->fac_id, 'identification' => $invoice->identificacion, 'patient' => $name, 'dni' => ($context['dni'] ?? null),
                    'coverage' => ($context['obra_social'] ?? null) ?? 'Sin contexto histórico', 'clinic' => ($context['sede'] ?? null) ?? 'Sin contexto histórico',
                    'period' => $invoice->fac_periodo, 'status' => InvoiceService::STATES[$invoice->fac_estado], 'amount' => (string) $amount, 'paid' => (string) $paid, 'balance' => (string) $balance,
                    'gap' => in_array($invoice->fac_id, $gapIds, true), 'portal' => $portal, 'email' => $email, 'institutional' => $institutional,
                    'group' => $institutional ? 'institutional-'.$invoice->fac_cli_id.'-'.$invoice->fac_os_id : ($invoice->fac_pac_id ? 'patient-'.$invoice->fac_pac_id : 'unknown-'.$invoice->fac_id)];
            });
            foreach (['amount', 'paid', 'balance'] as $key) {
                $totals[$key] = (string) $totals[$key];
            }
            $groups = $rows->groupBy('group')->map(function ($items) {
                $subtotal = BigInteger::zero();
                foreach ($items as $item) {
                    $subtotal = $subtotal->plus($item['balance']);
                }

                return ['name' => $items->first()['patient'], 'dni' => $items->first()['dni'], 'rows' => $items, 'balance' => (string) $subtotal];
            });

            $filterLabels = ['patient' => $filters['patient'] === 'institutional' ? 'Solo institucionales' : ($filters['patient'] !== '' ? (Paciente::find($filters['patient'])?->pac_nombre_completo ?? 'Paciente sin registro actual') : 'Todos / institucionales'), 'coverage' => $filters['coverage'] !== '' ? (ObraSocial::find($filters['coverage'])?->os_nombre ?? 'Sin registro actual') : 'Todas'];

            return compact('filters', 'filterLabels', 'rows', 'totals', 'groups');
        });
    }
}
