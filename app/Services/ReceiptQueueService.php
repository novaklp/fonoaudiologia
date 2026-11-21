<?php

namespace App\Services;

use App\Models\ReciboCobro;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Read-only queue derived from preserved receipt tasks, never from current coverage settings. */
class ReceiptQueueService
{
    public const TERMS = ['elapsed' => 'Plazo transcurrido', 'incomplete' => 'Plazo por revisar', 'within_term' => 'Dentro de plazo'];

    public function instant(?CarbonImmutable $at = null): CarbonImmutable
    {
        return ($at ?? CarbonImmutable::now('UTC'))->utc()->startOfSecond();
    }

    public function classify(ReciboCobro $receipt, CarbonImmutable $at): string
    {
        if (in_array($receipt->rec_estado, ['enviado', 'confirmado'], true)) {
            return $receipt->rec_estado;
        }
        if (! $receipt->rec_fecha_limite) {
            return 'incomplete';
        }

        return $this->instant($at)->greaterThan($receipt->rec_fecha_limite) ? 'elapsed' : 'within_term';
    }

    public function query(string $term = '', ?CarbonImmutable $at = null): Builder
    {
        Gate::authorize('viewAny', ReciboCobro::class);
        Validator::make(['term' => $term], ['term' => 'nullable|in:elapsed,incomplete,within_term'], [], ['term' => 'plazo de recibo'])->validate();
        $at = $this->instant($at);
        $query = ReciboCobro::query();
        if ($term !== '') {
            $query->whereIn('rec_estado', ['sin_solicitud', 'solicitado']);
            if ($term === 'incomplete') {
                $query->whereNull('rec_fecha_limite');
            } else {
                $query->where('rec_fecha_limite', $term === 'elapsed' ? '<' : '>=', $at);
            }
        }

        return $query;
    }

    public function summary(?CarbonImmutable $at = null): array
    {
        $at = $this->instant($at);
        $row = $this->query('', $at)->whereIn('rec_estado', ['sin_solicitud', 'solicitado'])
            ->selectRaw('COUNT(*) AS pending, SUM(CASE WHEN rec_fecha_limite < ? THEN 1 ELSE 0 END) AS elapsed, SUM(CASE WHEN rec_fecha_limite >= ? THEN 1 ELSE 0 END) AS within_term, SUM(CASE WHEN rec_fecha_limite IS NULL THEN 1 ELSE 0 END) AS incomplete', [$at, $at])->first();

        return ['pending' => (int) $row->pending, 'elapsed' => (int) $row->elapsed, 'incomplete' => (int) $row->incomplete, 'within_term' => (int) $row->within_term];
    }
}
