<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class WeeklyScheduleRules
{
    public const DAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public static function firstDate(string $from, int $day): CarbonImmutable
    {
        $date = CarbonImmutable::parse($from, config('consultorio.timezone'))->startOfDay();

        return $date->addDays(($day - $date->dayOfWeekIso + 7) % 7);
    }

    public static function sharesDate(string $fromA, string $toA, string $fromB, string $toB, int $day): bool
    {
        $from = max($fromA, $fromB);
        $to = min($toA, $toB);

        return $from <= $to && self::firstDate($from, $day)->toDateString() <= $to;
    }

    // Sweep ISO weeks rather than approximating sessions/month or iterating every date.
    public static function exceedsWeeklyLimit(iterable $slots, int $limit): bool
    {
        $events = [];
        foreach ($slots as $slot) {
            $first = self::firstDate($slot['from'], (int) $slot['day']);
            if ($first->toDateString() > $slot['to']) {
                continue;
            }
            $end = CarbonImmutable::parse($slot['to'], config('consultorio.timezone'))->startOfDay();
            $last = $end->subDays(($end->dayOfWeekIso - (int) $slot['day'] + 7) % 7);
            $startWeek = $first->startOfWeek(1)->toDateString();
            $endWeek = $last->startOfWeek(1)->addWeek()->toDateString();
            $events[$startWeek] = ($events[$startWeek] ?? 0) + 1;
            $events[$endWeek] = ($events[$endWeek] ?? 0) - 1;
        }
        ksort($events);
        $count = 0;
        foreach ($events as $delta) {
            $count += $delta;
            if ($count > $limit) {
                return true;
            }
        }

        return false;
    }
}
