<?php

namespace App\Services\Rooms;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Expands a repeat rule into occurrences.
 *
 * The rule is
 *   freq        daily | weekly | monthly | yearly
 *   interval    every n days / weeks / months / years (1-52)
 *   weekdays    weekly only: ISO weekdays 1 (Monday) to 7 (Sunday); empty = the weekday of the first occurrence
 *   month_mode  monthly only: "absolute" (the same day number, e.g. the 15th) or "relative" (the same
 *               weekday of the month, e.g. the second Tuesday; the fifth one means the last)
 *   until       last local date (Y-m-d), inclusive
 *   count       or: total number of occurrences, the first included
 *
 * Dates are generated in local time and only then turned into UTC, so a meeting at 10:00 stays at 10:00
 * across daylight-saving changes. Months and years without the day (31st, 29 February) are skipped.
 */
class Recurrence
{
    public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'yearly'];

    /** The most occurrences one rule may create. */
    public const MAX = 366;

    /**
     * Check and clean a rule from user input.
     *
     * @throws InvalidArgumentException with a translation key under rooms.errors
     */
    public function normalise(array $rule): array
    {
        $freq = (string) ($rule['freq'] ?? '');
        if (! in_array($freq, self::FREQUENCIES, true)) {
            throw new InvalidArgumentException('rooms.errors.repeat_freq');
        }
        $interval = (int) ($rule['interval'] ?? 1);
        if ($interval < 1 || $interval > 52) {
            throw new InvalidArgumentException('rooms.errors.repeat_interval');
        }
        $until = ($rule['until'] ?? null) ?: null;
        if ($until !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $until)) {
            throw new InvalidArgumentException('rooms.errors.repeat_until');
        }
        $count = ($rule['count'] ?? null) ?: null;
        if ($count !== null && ((int) $count < 1 || (int) $count > self::MAX)) {
            throw new InvalidArgumentException('rooms.errors.repeat_count');
        }
        if ($until === null && $count === null) {
            throw new InvalidArgumentException('rooms.errors.repeat_end');
        }
        $weekdays = array_values(array_unique(array_filter(array_map('intval', (array) ($rule['weekdays'] ?? [])), fn ($d) => $d >= 1 && $d <= 7)));
        sort($weekdays);
        $mode = ($rule['month_mode'] ?? 'absolute') === 'relative' ? 'relative' : 'absolute';

        return [
            'freq' => $freq, 'interval' => $interval,
            'weekdays' => $freq === 'weekly' ? $weekdays : [],
            'month_mode' => $freq === 'monthly' ? $mode : null,
            'until' => $until, 'count' => $count !== null ? (int) $count : null,
        ];
    }

    /**
     * Occurrences of a rule as local dates, the first one included.
     *
     * @param  CarbonImmutable  $first  local date of the first occurrence (time ignored)
     * @param  string|null  $stopAfter  local Y-m-d: do not generate beyond it (the horizon)
     * @return string[] Y-m-d dates in order
     */
    public function dates(CarbonImmutable $first, array $rule, ?string $stopAfter = null, int $limit = self::MAX): array
    {
        $first = $first->startOfDay();
        $until = $rule['until'] ?? null;
        $last = collect([$until, $stopAfter])->filter()->min();
        $maxCount = min($limit, (int) (($rule['count'] ?? null) ?: $limit));
        $interval = max(1, (int) ($rule['interval'] ?? 1));

        $dates = [];
        $push = function (CarbonImmutable $d) use (&$dates, $last, $first, $maxCount): bool {
            if ($d < $first) {
                return true;
            }
            if (($last !== null && $d->format('Y-m-d') > $last) || count($dates) >= $maxCount) {
                return false;
            }
            $dates[] = $d->format('Y-m-d');

            return true;
        };

        // A hard stop for rules that can never reach their end (e.g. "31st" with no count and a distant until).
        $guard = 0;
        switch ($rule['freq']) {
            case 'daily':
                for ($i = 0; $guard++ < 4000; $i++) {
                    if (! $push($first->addDays($i * $interval))) {
                        break;
                    }
                }
                break;

            case 'weekly':
                $weekdays = $rule['weekdays'] ?: [$first->dayOfWeekIso];
                $weekStart = $first->startOfWeek();
                for ($w = 0; $guard++ < 1000; $w++) {
                    $monday = $weekStart->addWeeks($w * $interval);
                    $stop = false;
                    foreach ($weekdays as $wd) {
                        if (! $push($monday->addDays($wd - 1))) {
                            $stop = true;
                            break;
                        }
                    }
                    if ($stop) {
                        break;
                    }
                }
                break;

            case 'monthly':
                $nth = (int) ceil($first->day / 7);
                for ($m = 0; $guard++ < 600; $m++) {
                    $month = $first->startOfMonth()->addMonthsNoOverflow($m * $interval);
                    $date = ($rule['month_mode'] ?? 'absolute') === 'relative'
                        ? $this->nthWeekday($month, $first->dayOfWeekIso, $nth)
                        : ($first->day <= $month->daysInMonth ? $month->setDay($first->day) : null);
                    if ($date === null) {
                        if ($last !== null && $month->format('Y-m-d') > $last) {
                            break;
                        }

                        continue;
                    }
                    if (! $push($date)) {
                        break;
                    }
                }
                break;

            case 'yearly':
                for ($y = 0; $guard++ < 200; $y++) {
                    $year = $first->year + $y * $interval;
                    $valid = checkdate($first->month, $first->day, $year);
                    if (! $valid) {
                        if ($last !== null && sprintf('%04d-01-01', $year) > $last) {
                            break;
                        }

                        continue;
                    }
                    if (! $push($first->setDate($year, $first->month, $first->day))) {
                        break;
                    }
                }
                break;
        }

        return $dates;
    }

    /**
     * UTC [start, end] pairs for a rule.
     *
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}> start, end, local date
     */
    public function occurrences(string $firstDate, string $time, int $minutes, array $rule, ?string $stopAfter = null): array
    {
        $out = [];
        foreach ($this->dates(CarbonImmutable::createFromFormat('Y-m-d', $firstDate, Zone::tz()), $rule, $stopAfter) as $date) {
            $start = Zone::utc($date, $time);
            $out[] = [$start, $start->addMinutes($minutes), $date];
        }

        return $out;
    }

    /** The nth (1-5) weekday of a month; 5 means the last one. */
    private function nthWeekday(CarbonImmutable $month, int $isoWeekday, int $nth): ?CarbonImmutable
    {
        $first = $month->startOfMonth();
        $offset = ($isoWeekday - $first->dayOfWeekIso + 7) % 7;
        $day = $first->addDays($offset);
        if ($nth >= 5) {
            while ($day->addWeek()->month === $month->month) {
                $day = $day->addWeek();
            }

            return $day;
        }

        return $day->addWeeks($nth - 1);
    }
}
