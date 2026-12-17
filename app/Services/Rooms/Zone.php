<?php

namespace App\Services\Rooms;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/** The company's timezone: bookings are stored in UTC and everything people type or read is local time. */
class Zone
{
    public static function tz(): string
    {
        return (string) setting('timezone', 'Europe/Athens');
    }

    /** Now, in local time. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz());
    }

    /** A UTC timestamp (or anything Carbon reads as UTC) as local time. */
    public static function local(mixed $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, 'UTC')->setTimezone(self::tz());
    }

    /** Local "2026-12-17" + "14:30" as a UTC instant. Times inside a spring-forward gap move forward. */
    public static function utc(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.substr($time, 0, 5), self::tz())->utc();
    }

    /** Midnight (local) at the start of the given local date, as UTC. */
    public static function dayStartUtc(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date.' 00:00:00', self::tz())->utc();
    }

    /** "07:00" as minutes since midnight. */
    public static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hhmm, 0, 5)));

        return $h * 60 + $m;
    }

    public static function hhmm(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** "45 min", "2 h" or "1 h 30 min". */
    public static function duration(int $minutes): string
    {
        if ($minutes < 60) {
            return __('rooms.time.minutes', ['count' => $minutes]);
        }

        return $minutes % 60 === 0
            ? __('rooms.time.hours', ['count' => intdiv($minutes, 60)])
            : __('rooms.time.hours_minutes', ['h' => intdiv($minutes, 60), 'm' => $minutes % 60]);
    }

    public static function toCarbon(CarbonImmutable $value): Carbon
    {
        return Carbon::instance($value);
    }
}
