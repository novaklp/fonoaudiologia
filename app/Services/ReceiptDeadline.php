<?php

namespace App\Services;

use App\Models\CobroBancario;
use Carbon\CarbonImmutable;

/** Read-only interpretation of the coverage snapshot, never current catalog data. */
class ReceiptDeadline
{
    public function inspect(CobroBancario $collection): array
    {
        $context = $collection->cob_contexto ?? [];
        $required = $context['requiere_recibo'] ?? null;
        $result = ['required' => $required, 'deadline' => null, 'hours' => null, 'state' => 'incomplete'];
        if ($required === false) {
            return array_replace($result, ['state' => 'not_required']);
        }
        if ($required !== true) {
            return $result;
        }
        $value = $context['plazo_recibo_horas'] ?? null;
        $hours = is_int($value) || (is_string($value) && ctype_digit($value))
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 8760]]) : false;
        if ($hours === false || $collection->cob_acreditado_at === null) {
            return $result;
        }
        $deadline = CarbonImmutable::instance($collection->cob_acreditado_at)->utc()->addHours($hours);

        return array_replace($result, ['deadline' => $deadline, 'hours' => $hours, 'state' => CarbonImmutable::now('UTC')->greaterThan($deadline) ? 'elapsed' : 'within_term']);
    }
}
