<?php

namespace App\Support;

use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * Which picture the home page's illustrated header (Pastel, Cartoon) shows: morning, afternoon, evening or night.
 * "Follow the sun" (the default) works it out from the real sunrise and sunset where the company is, so the picture turns to
 * evening at 15:45 in December and at 20:30 in June. The company's place is the pack's `location` (latitude, longitude), or the
 * place of its timezone (Europe/Athens → Athens). The greeting ("Good morning") follows the clock instead, see clockPart().
 */
class SunScene
{
    public const SCENES = ['morning', 'afternoon', 'evening', 'night'];

    /** Athens, when nothing better is known. */
    private const FALLBACK = [37.9838, 23.7275];

    /** @return array{0: float, 1: float} latitude, longitude */
    public function location(): array
    {
        $set = (array) setting('location', []);
        if (isset($set['latitude'], $set['longitude']) && is_numeric($set['latitude']) && is_numeric($set['longitude'])) {
            return [(float) $set['latitude'], (float) $set['longitude']];
        }
        try {
            $place = (new DateTimeZone(Zone::tz()))->getLocation();
        } catch (\Throwable) {
            $place = false;
        }
        if (is_array($place) && ($place['latitude'] ?? 0) != 0 && ($place['longitude'] ?? 0) != 0 && $place['latitude'] > -90 && $place['latitude'] < 90) {
            return [(float) $place['latitude'], (float) $place['longitude']];
        }

        return self::FALLBACK;
    }

    /** The part of the day by the sun: night between the end and the start of civil twilight, evening for the last hour and a half of daylight. */
    public function part(?CarbonImmutable $now = null): string
    {
        $now ??= Zone::now();
        [$lat, $lng] = $this->location();
        $noon = $now->setTimezone(Zone::tz())->setTime(12, 0);
        $sun = @date_sun_info($noon->getTimestamp(), $lat, $lng);
        foreach (['civil_twilight_begin', 'civil_twilight_end', 'sunset', 'transit'] as $key) {
            if (! isset($sun[$key]) || ! is_int($sun[$key])) {
                return $this->clockPart($now); // polar day or night: no sunrise to follow
            }
        }
        $t = $now->getTimestamp();

        return match (true) {
            $t < $sun['civil_twilight_begin'], $t >= $sun['civil_twilight_end'] => 'night',
            $t < $sun['transit'] => 'morning',
            $t < $sun['sunset'] - 90 * 60 => 'afternoon',
            default => 'evening',
        };
    }

    /** By the clock: what people say ("good morning" until noon, "good evening" from six). */
    public function clockPart(?CarbonImmutable $now = null): string
    {
        $hour = (int) ($now ?? Zone::now())->setTimezone(Zone::tz())->format('G');

        return match (true) {
            $hour < 5 => 'night',
            $hour < 12 => 'morning',
            $hour < 18 => 'afternoon',
            default => 'evening',
        };
    }
}
