<?php

namespace Tests\Feature;

use App\Services\WeeklyScheduleRules;
use Tests\TestCase;

class WeeklyScheduleRulesTest extends TestCase
{
    public function test_date_overlap_requires_an_actual_occurrence_of_the_weekday(): void
    {
        $this->assertFalse(WeeklyScheduleRules::sharesDate('2026-01-05', '2026-01-07', '2026-01-06', '2026-01-12', 1));
        $this->assertTrue(WeeklyScheduleRules::sharesDate('2026-01-05', '2026-01-12', '2026-01-12', '2026-01-19', 1));
        $this->assertFalse(WeeklyScheduleRules::sharesDate('2026-01-05', '2026-01-12', '2026-01-13', '2026-01-19', 1));
    }

    public function test_weekly_limit_accounts_for_partial_weeks_and_replacement_on_other_weeks(): void
    {
        $slots = [
            ['from' => '2026-01-05', 'to' => '2026-01-05', 'day' => 1],
            ['from' => '2026-01-08', 'to' => '2026-01-08', 'day' => 4],
        ];
        $this->assertTrue(WeeklyScheduleRules::exceedsWeeklyLimit($slots, 1));
        $this->assertFalse(WeeklyScheduleRules::exceedsWeeklyLimit($slots, 2));
        $slots[1] = ['from' => '2026-01-15', 'to' => '2026-01-15', 'day' => 4];
        $this->assertFalse(WeeklyScheduleRules::exceedsWeeklyLimit($slots, 1));
    }

    public function test_weekly_limit_works_across_year_boundary_without_a_month_conversion(): void
    {
        $slots = [
            ['from' => '2026-12-28', 'to' => '2027-01-03', 'day' => 1],
            ['from' => '2026-12-28', 'to' => '2027-01-03', 'day' => 5],
        ];
        $this->assertTrue(WeeklyScheduleRules::exceedsWeeklyLimit($slots, 1));
        $this->assertFalse(WeeklyScheduleRules::exceedsWeeklyLimit($slots, 2));
    }
}
