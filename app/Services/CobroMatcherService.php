<?php

namespace App\Services;

use App\Models\Factura;
use App\Models\ObraSocial;
use Illuminate\Support\Collection;

class CobroMatcherService
{
    private const TOLERANCE_MINOR = 100; // ± $1.00

    private const MAX_SUBSET_CANDIDATES = 24;

    private const MAX_SUBSET_SIZE = 6;

    private const MAX_SUBSET_NODES = 4000;

    private const ALIASES = [
        'viajantes' => 'andar',
        'osvvra' => 'andar',
        'pasteleros' => 'elevar',
        'ddm' => 'premedic',
        'premedic' => 'premedic',
        'viasano' => 'osmiss',
        'construirsalud' => 'ospecon',
        'uocra' => 'ospecon',
        'alimentacion' => 'ospia',
        'maestranza' => 'ospm',
        'sanidad' => 'ospsa',
        'ospsa' => 'ospsa',
        'telecomunicaciones' => 'ospetelco',
        'ospetelco' => 'ospetelco',
        'policiafederal' => 'bienestar',
        'supbienestar' => 'bienestar',
        'hominis' => 'hominis',
        'unionpersonal' => 'unionpersonal',
        'ospesgype' => 'ospesgype',
        'osuthgra' => 'osuthgra',
        'osecac' => 'osecac',
        'osmata' => 'osmata',
        'osdepym' => 'osdepym',
        'ospoce' => 'ospoce',
        'ospatca' => 'ospatca',
        'upcn' => 'upcn',
        'apres' => 'apres',
        'osde' => 'osde',
        'galeno' => 'galeno',
    ];

    private const STOP_WORDS = [
        'LINK', 'TRANSF', 'TRANSFERENCIA', 'PAGO', 'BNA', 'BIP', 'BANCO', 'PROVINCIA',
        'OBRA', 'SOCIAL', 'ORDEN', 'FACTURA', 'HONORARIOS', 'LIQ', 'LIQUIDACION', 'REF', 'NRO',
    ];

    /** @return array<string, mixed> */
    public function match(array $extracted): array
    {
        $coverage = $this->findCoverage(
            $extracted['emisor_cuit'] ?? null,
            $extracted['emisor_nombre'] ?? null
        );
        $coverageMatchReason = $coverage ? $this->coverageReason(
            $extracted['emisor_cuit'] ?? null,
            $extracted['emisor_nombre'] ?? null,
            $coverage
        ) : null;

        $mentioned = is_array($extracted['nro_facturas_mencionadas'] ?? null)
            ? $extracted['nro_facturas_mencionadas']
            : [];

        $directInvoices = $mentioned !== []
            ? $this->matchDirectInvoices($mentioned, $coverage?->os_id)
            : collect();

        if (! $coverage && $directInvoices->isNotEmpty()) {
            $distinctOs = $directInvoices->pluck('fac_os_id')->unique()->filter();
            if ($distinctOs->count() === 1) {
                $coverage = ObraSocial::find($distinctOs->first());
                $coverageMatchReason = 'Obra social inferida por N° de factura';
            }
        }

        $pending = $coverage
            ? Factura::exigibles()
                ->whereDoesntHave('imputaciones')
                ->where('fac_os_id', $coverage->os_id)
                ->with('pac')
                ->orderBy('fac_periodo')
                ->orderBy('fac_id')
                ->get()
            : collect();

        $patientHints = $this->extractPatientHints($extracted['referencia_bancaria'] ?? null, $extracted['observaciones_detectadas'] ?? null);
        $prioritized = $this->prioritizePending($pending, $patientHints);

        $targetMinor = $this->resolveTargetMinor($extracted);
        $suggestedIds = [];
        $confidence = 'sin_coincidencia';
        $reason = null;

        if ($directInvoices->isNotEmpty()) {
            $filteredDirect = $coverage
                ? $directInvoices->where('fac_os_id', $coverage->os_id)->values()
                : $directInvoices->values();
            if ($filteredDirect->isNotEmpty()) {
                $suggestedIds = $filteredDirect->pluck('fac_id')->map(fn ($id) => (int) $id)->all();
                $directSum = $filteredDirect->sum(fn (Factura $f) => ExactDecimal::minor($f->fac_importe_bruto));
                $matchesAmount = $targetMinor > 0 && abs($directSum - $targetMinor) <= self::TOLERANCE_MINOR;
                $confidence = $matchesAmount || $targetMinor === 0 ? 'exacto' : 'parcial';
                $count = count($suggestedIds);
                $reason = $count === 1
                    ? 'Coincidencia exacta por N° de factura'
                    : 'Coincidencia directa por N° de '.$count.' facturas';
            }
        }

        if ($suggestedIds === [] && $prioritized->isNotEmpty() && $targetMinor > 0) {
            $single = $prioritized->first(fn (Factura $f) => abs(ExactDecimal::minor($f->fac_importe_bruto) - $targetMinor) <= self::TOLERANCE_MINOR);
            if ($single) {
                $suggestedIds = [(int) $single->fac_id];
                $confidence = 'exacto';
                $reason = $coverageMatchReason
                    ? $coverageMatchReason.' + importe exacto'
                    : 'Coincidencia exacta de importe';
            } else {
                $subset = $this->findSubsetSum($prioritized, $targetMinor);
                if ($subset !== null) {
                    $suggestedIds = array_map(fn (Factura $f) => (int) $f->fac_id, $subset);
                    $confidence = 'suma_exacta';
                    $reason = 'Suma exacta de '.count($suggestedIds).' facturas pendientes';
                }
            }
        }

        $selectedSumMinor = $pending
            ->whereIn('fac_id', $suggestedIds)
            ->sum(fn (Factura $f) => ExactDecimal::minor($f->fac_importe_bruto));

        $diffMinor = $targetMinor - $selectedSumMinor;

        return [
            'confidence' => $confidence,
            'reason' => $reason,
            'coverage_id' => $coverage?->os_id,
            'coverage_name' => $coverage?->os_nombre,
            'coverage_reason' => $coverageMatchReason,
            'suggested_invoice_ids' => $suggestedIds,
            'target_amount' => CollectionService::decimal(max(0, $targetMinor)),
            'selected_amount' => CollectionService::decimal(max(0, $selectedSumMinor)),
            'difference_minor' => $diffMinor,
            'difference_display' => ($diffMinor < 0 ? '-' : '').CollectionService::decimal(abs($diffMinor)),
            'pending_invoices' => $prioritized->map(fn (Factura $f) => [
                'fac_id' => $f->fac_id,
                'identificacion' => $f->identificacion,
                'paciente' => $f->fac_contexto['paciente'] ?? $f->pac?->pac_nombre_completo ?? 'Institucional',
                'periodo' => $f->fac_periodo,
                'importe_bruto' => $f->fac_importe_bruto,
                'suggested' => in_array((int) $f->fac_id, $suggestedIds, true),
            ])->values()->all(),
        ];
    }

    private function findCoverage(?string $cuit, ?string $emisor): ?ObraSocial
    {
        if ($cuit) {
            $digits = preg_replace('/\D+/', '', $cuit);
            if (strlen((string) $digits) === 11) {
                $byCuit = ObraSocial::whereNotNull('os_cuit')->get()->first(
                    fn (ObraSocial $os) => preg_replace('/\D+/', '', (string) $os->os_cuit) === $digits
                );
                if ($byCuit) {
                    return $byCuit;
                }
            }
        }

        if (! $emisor || trim($emisor) === '') {
            return null;
        }

        $needle = $this->normalizeText($emisor);
        if (strlen($needle) < 3) {
            return null;
        }

        $all = ObraSocial::orderBy('os_id')->get();
        $directMatches = $all->filter(function (ObraSocial $os) use ($needle) {
            $target = $this->normalizeText($os->os_nombre);

            return $target === $needle || str_contains($target, $needle) || str_contains($needle, $target);
        });
        if ($directMatches->count() === 1) {
            return $directMatches->first();
        }

        foreach (self::ALIASES as $alias => $canonical) {
            if (str_contains($needle, $alias)) {
                $aliased = $all->filter(fn (ObraSocial $os) => str_contains($this->normalizeText($os->os_nombre), $canonical));
                if ($aliased->count() === 1) {
                    return $aliased->first();
                }
            }
        }

        return null;
    }

    private function coverageReason(?string $cuit, ?string $emisor, ObraSocial $coverage): string
    {
        if ($cuit && preg_replace('/\D+/', '', (string) $coverage->os_cuit) === preg_replace('/\D+/', '', $cuit)) {
            return 'Coincidencia por CUIT';
        }

        return $emisor ? 'Coincidencia por emisor' : 'Obra social identificada';
    }

    /** @return Collection<int, Factura> */
    private function matchDirectInvoices(array $mentions, ?int $coverageId): Collection
    {
        $parsedTargets = [];
        foreach ($mentions as $raw) {
            $clean = trim((string) $raw);
            if (preg_match('/(\d{1,5})\s*[-–]\s*(\d{1,8})/', $clean, $m)) {
                $parsedTargets[] = ['pv' => (int) ltrim($m[1], '0'), 'num' => (int) ltrim($m[2], '0')];
            } elseif (preg_match('/(\d{1,8})/', $clean, $m)) {
                $num = (int) ltrim($m[1], '0');
                if ($num > 0) {
                    $parsedTargets[] = ['pv' => null, 'num' => $num];
                }
            }
        }

        if ($parsedTargets === []) {
            return collect();
        }

        $candidates = Factura::exigibles()
            ->whereDoesntHave('imputaciones')
            ->when($coverageId, fn ($q) => $q->where('fac_os_id', $coverageId))
            ->with(['pac', 'os'])
            ->get();

        return $candidates->filter(function (Factura $invoice) use ($parsedTargets) {
            $invPv = (int) ltrim((string) $invoice->fac_punto_venta, '0');
            $invNum = (int) ltrim((string) $invoice->fac_numero, '0');
            foreach ($parsedTargets as $t) {
                if ($t['num'] !== $invNum) {
                    continue;
                }
                if ($t['pv'] === null || $t['pv'] === $invPv) {
                    return true;
                }
            }

            return false;
        })->values();
    }

    /** @return array<int, string> */
    private function extractPatientHints(?string $reference, ?string $notes): array
    {
        $source = trim(($reference ?? '').' '.($notes ?? ''));
        if ($source === '') {
            return [];
        }
        preg_match_all('/[A-ZÁÉÍÓÚÑ]{4,}/u', mb_strtoupper($source), $matches);
        $tokens = [];
        foreach ($matches[0] ?? [] as $word) {
            if (! in_array($word, self::STOP_WORDS, true)) {
                $tokens[] = $this->normalizeText($word);
            }
        }

        return array_values(array_unique($tokens));
    }

    /** @param Collection<int, Factura> $pending */
    private function prioritizePending(Collection $pending, array $patientHints): Collection
    {
        if ($patientHints === []) {
            return $pending->values();
        }

        return $pending->sortBy(function (Factura $f) use ($patientHints) {
            $name = $this->normalizeText((string) ($f->fac_contexto['paciente'] ?? $f->pac?->pac_nombre_completo ?? ''));
            $matched = false;
            foreach ($patientHints as $hint) {
                if ($hint !== '' && str_contains($name, $hint)) {
                    $matched = true;
                    break;
                }
            }

            return ($matched ? '0-' : '1-').$f->fac_periodo.'-'.str_pad((string) $f->fac_id, 10, '0', STR_PAD_LEFT);
        })->values();
    }

    private function resolveTargetMinor(array $extracted): int
    {
        foreach (['importe_bruto', 'importe_neto'] as $key) {
            if (! empty($extracted[$key])) {
                $canonical = ExactDecimal::canonical((string) $extracted[$key]);
                if ($canonical !== null) {
                    $minor = ExactDecimal::minor($canonical);
                    if ($minor > 0) {
                        return $minor;
                    }
                }
            }
        }

        return 0;
    }

    /** @return array<int, Factura>|null */
    private function findSubsetSum(Collection $pending, int $targetMinor): ?array
    {
        $items = $pending->take(self::MAX_SUBSET_CANDIDATES)->values()->all();
        $count = count($items);
        if ($count < 2) {
            return null;
        }

        $amounts = array_map(fn (Factura $f) => ExactDecimal::minor($f->fac_importe_bruto), $items);
        $nodes = 0;

        for ($size = 2; $size <= min(self::MAX_SUBSET_SIZE, $count); $size++) {
            $chosen = [];
            $found = $this->dfsSubset($items, $amounts, 0, $size, 0, $targetMinor, $chosen, $nodes);
            if ($found !== null) {
                return $found;
            }
            if ($nodes >= self::MAX_SUBSET_NODES) {
                break;
            }
        }

        return null;
    }

    /** @return array<int, Factura>|null */
    private function dfsSubset(
        array $items,
        array $amounts,
        int $start,
        int $remaining,
        int $currentSum,
        int $targetMinor,
        array &$chosen,
        int &$nodes
    ): ?array {
        if ($nodes >= self::MAX_SUBSET_NODES) {
            return null;
        }
        $nodes++;

        if ($remaining === 0) {
            return abs($currentSum - $targetMinor) <= self::TOLERANCE_MINOR ? $chosen : null;
        }

        if ($currentSum > $targetMinor + self::TOLERANCE_MINOR) {
            return null;
        }

        $limit = count($items) - $remaining;
        for ($i = $start; $i <= $limit; $i++) {
            $chosen[] = $items[$i];
            $result = $this->dfsSubset($items, $amounts, $i + 1, $remaining - 1, $currentSum + $amounts[$i], $targetMinor, $chosen, $nodes);
            if ($result !== null) {
                return $result;
            }
            array_pop($chosen);
            if ($nodes >= self::MAX_SUBSET_NODES) {
                return null;
            }
        }

        return null;
    }

    private function normalizeText(string $value): string
    {
        $lower = mb_strtolower($value);
        $replaced = strtr($lower, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return preg_replace('/[^a-z0-9]/', '', $replaced) ?? '';
    }
}
