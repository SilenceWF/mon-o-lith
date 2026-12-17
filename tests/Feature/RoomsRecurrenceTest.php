<?php

namespace Tests\Feature;

use App\Services\Rooms\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class RoomsRecurrenceTest extends TestCase
{
    use RefreshDatabase;

    private function dates(string $first, array $rule, ?string $stop = null): array
    {
        $r = new Recurrence;

        return $r->dates(CarbonImmutable::parse($first, 'Europe/Athens'), $r->normalise($rule + ['interval' => 1]), $stop);
    }

    public function test_daily_with_a_count_and_an_interval(): void
    {
        $this->assertSame(['2026-12-14', '2026-12-16', '2026-12-18'], $this->dates('2026-12-14', ['freq' => 'daily', 'interval' => 2, 'count' => 3]));
    }

    public function test_weekly_on_chosen_weekdays_starts_at_the_first_date(): void
    {
        // Wednesday 25 March: Monday of that week is before the first date and is not used.
        $this->assertSame(
            ['2026-03-25', '2026-03-30', '2026-04-01', '2026-04-06', '2026-04-08'],
            $this->dates('2026-03-25', ['freq' => 'weekly', 'weekdays' => [1, 3], 'count' => 5]),
        );
    }

    public function test_weekly_without_weekdays_uses_the_weekday_of_the_first_date_and_every_other_week(): void
    {
        $this->assertSame(['2026-12-14', '2026-12-28', '2027-01-11'], $this->dates('2026-12-14', ['freq' => 'weekly', 'interval' => 2, 'count' => 3]));
    }

    public function test_monthly_on_the_same_day_skips_months_without_it(): void
    {
        $this->assertSame(
            ['2026-01-31', '2026-03-31', '2026-05-31', '2026-07-31', '2026-08-31'],
            $this->dates('2026-01-31', ['freq' => 'monthly', 'count' => 5]),
        );
    }

    public function test_monthly_on_the_same_weekday_follows_the_nth_weekday_and_the_fifth_means_last(): void
    {
        // 8 December 2026 is the second Tuesday.
        $this->assertSame(['2026-12-08', '2027-01-12', '2027-02-09'], $this->dates('2026-12-08', ['freq' => 'monthly', 'month_mode' => 'relative', 'until' => '2027-03-01']));
        // 29 December 2026 is the fifth Tuesday: the last Tuesday of each month.
        $this->assertSame(['2026-12-29', '2027-01-26', '2027-02-23'], $this->dates('2026-12-29', ['freq' => 'monthly', 'month_mode' => 'relative', 'count' => 3]));
    }

    public function test_yearly_skips_29_february_in_ordinary_years(): void
    {
        $this->assertSame(['2024-02-29', '2028-02-29'], $this->dates('2024-02-29', ['freq' => 'yearly', 'until' => '2029-01-01']));
    }

    public function test_until_is_inclusive_and_the_horizon_caps_generation(): void
    {
        $this->assertSame(['2026-12-14', '2026-12-15', '2026-12-16'], $this->dates('2026-12-14', ['freq' => 'daily', 'until' => '2026-12-16']));
        $this->assertSame(['2026-12-14', '2026-12-15'], $this->dates('2026-12-14', ['freq' => 'daily', 'until' => '2027-12-31'], '2026-12-15'));
    }

    public function test_no_rule_creates_more_than_the_maximum(): void
    {
        $this->assertCount(Recurrence::MAX, $this->dates('2026-01-01', ['freq' => 'daily', 'until' => '2030-12-31']));
    }

    public function test_a_meeting_stays_at_the_same_local_time_across_the_spring_and_autumn_changes(): void
    {
        $this->markInstalled();
        $r = new Recurrence;
        $rule = $r->normalise(['freq' => 'daily', 'until' => '2026-03-31']);
        $spring = collect($r->occurrences('2026-03-27', '10:00', 60, $rule))->mapWithKeys(fn ($o) => [$o[2] => $o[0]->format('H:i')]);
        // Europe/Athens: UTC+2 until 29 March 03:00, then UTC+3.
        $this->assertSame(['2026-03-27' => '08:00', '2026-03-28' => '08:00', '2026-03-29' => '07:00', '2026-03-30' => '07:00', '2026-03-31' => '07:00'], $spring->all());

        $rule = $r->normalise(['freq' => 'daily', 'until' => '2026-10-27']);
        $autumn = collect($r->occurrences('2026-10-24', '10:00', 60, $rule))->mapWithKeys(fn ($o) => [$o[2] => $o[0]->format('H:i')]);
        // Back to UTC+2 on 25 October.
        $this->assertSame(['2026-10-24' => '07:00', '2026-10-25' => '08:00', '2026-10-26' => '08:00', '2026-10-27' => '08:00'], $autumn->all());
    }

    public function test_the_end_is_the_start_plus_the_duration(): void
    {
        $this->markInstalled();
        $r = new Recurrence;
        [$o] = $r->occurrences('2026-12-14', '10:00', 90, $r->normalise(['freq' => 'daily', 'count' => 1]));

        $this->assertSame('09:30', $o[1]->format('H:i'));
    }

    public function test_bad_rules_are_refused_with_a_message_key(): void
    {
        $r = new Recurrence;
        foreach ([
            [['freq' => 'hourly', 'count' => 3], 'rooms.errors.repeat_freq'],
            [['freq' => 'daily', 'interval' => 0, 'count' => 3], 'rooms.errors.repeat_interval'],
            [['freq' => 'daily', 'interval' => 53, 'count' => 3], 'rooms.errors.repeat_interval'],
            [['freq' => 'daily', 'until' => '17/12/2026'], 'rooms.errors.repeat_until'],
            [['freq' => 'daily', 'count' => 400], 'rooms.errors.repeat_count'],
            [['freq' => 'daily'], 'rooms.errors.repeat_end'],
        ] as [$rule, $key]) {
            try {
                $r->normalise($rule);
                $this->fail("expected $key");
            } catch (InvalidArgumentException $e) {
                $this->assertSame($key, $e->getMessage());
            }
        }
    }
}
