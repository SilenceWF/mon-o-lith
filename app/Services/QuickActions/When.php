<?php

namespace App\Services\QuickActions;

use Carbon\CarbonImmutable;

/**
 * Reads a day and a time out of a sentence, in English and Greek, and hands back the sentence without them:
 *
 *   "call Maria tomorrow 15:30"      → text "call Maria",  date tomorrow, time 15:30
 *   "κλήση στη Μαρία την Παρασκευή"  → text "κλήση στη Μαρία", date next Friday
 *   "stretch in 2h"                  → time two hours from now
 *   "standup 9:30-10:15"             → time 09:30, until 10:15
 *
 * Words are compared ignoring capitals and Greek accents. Nothing is guessed: what is not recognised stays in the text.
 */
class When
{
    /** @var array<string, int> ISO weekday (1 = Monday), written out in full: recognised anywhere */
    private const DAYS = [
        'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7,
        'δευτερα' => 1, 'τριτη' => 2, 'τεταρτη' => 3, 'πεμπτη' => 4, 'παρασκευη' => 5, 'σαββατο' => 6, 'κυριακη' => 7,
    ];

    /** Short forms are also ordinary words ("sat", "sun"), so they only count after "next" or "on" (or the Greek article). */
    private const SHORT_DAYS = [
        'mon' => 1, 'tue' => 2, 'tues' => 2, 'wed' => 3, 'thu' => 4, 'thur' => 4, 'thurs' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7,
        'δευ' => 1, 'τρι' => 2, 'τετ' => 3, 'πεμ' => 4, 'παρ' => 5, 'σαβ' => 6, 'κυρ' => 7,
    ];

    /** Lower case, no Greek accents, final sigma as plain sigma: the form words are compared in. */
    public static function fold(string $text): string
    {
        return strtr(mb_strtolower($text), [
            'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ϊ' => 'ι', 'ϋ' => 'υ', 'ΐ' => 'ι', 'ΰ' => 'υ', 'ς' => 'σ',
        ]);
    }

    /**
     * @param  bool  $loose  also read bare hours like "10-11" or "2 to 3" as a time range (for sentences about meetings, where a number
     *                       range is not likely to be anything else)
     * @return array{text: string, date: ?string, time: ?string, until: ?string, relative: bool}
     *                                                                                           date is "Y-m-d", time and until "H:i" (local time); relative is true for "in 2h", where date and time are both set
     */
    public static function parse(string $input, CarbonImmutable $now, bool $loose = false): array
    {
        $text = ' '.preg_replace('/\s+/u', ' ', trim(self::fold($input))).' ';
        $original = ' '.preg_replace('/\s+/u', ' ', trim($input)).' ';
        $date = null;
        $time = null;
        $until = null;
        $relative = false;
        $cut = []; // [start, length] of what was read, in $text (folded text has the same byte layout as the original for these words)

        $edge = '(?<![\p{L}\p{N}:])';
        $end = '(?![\p{L}\p{N}])';

        // in 2h, in 45 minutes, in 3 days, σε 2 ωρες, σε 30 λεπτα, σε 2 μερες, σε 1 εβδομαδα
        if (preg_match('/'.$edge.'(?:in|σε)\s+(\d{1,3})\s*(m|min|mins|minutes?|h|hr|hrs|hours?|d|days?|w|weeks?|λεπτα|λεπτο|λ|ωρες|ωρα|ω|μερες|μερα|ημερες|ημερα|εβδομαδες|εβδομαδα)'.$end.'/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            $n = (int) $m[1][0];
            $unit = $m[2][0];
            $at = match (true) {
                in_array($unit, ['m', 'min', 'mins', 'minute', 'minutes', 'λεπτα', 'λεπτο', 'λ'], true) => $now->addMinutes($n),
                in_array($unit, ['h', 'hr', 'hrs', 'hour', 'hours', 'ωρες', 'ωρα', 'ω'], true) => $now->addHours($n),
                in_array($unit, ['d', 'day', 'days', 'μερες', 'μερα', 'ημερες', 'ημερα'], true) => $now->addDays($n)->setTime((int) $now->format('H'), (int) $now->format('i')),
                default => $now->addWeeks($n)->setTime((int) $now->format('H'), (int) $now->format('i')),
            };
            $date = $at->format('Y-m-d');
            $time = $at->format('H:i');
            $relative = true;
            $cut[] = [$m[0][1], strlen($m[0][0])];
        }

        // a clock time (or a range): 15:30, 9.30, 15:30-16:45, at 3pm, 3 pm, στις 15:30, στις 3
        if (! $relative) {
            $range = '/'.$edge.'(?:at|στισ|στις|τισ|τις|@)?\s*(\d{1,2})[:.](\d{2})\s*(am|pm|πμ|μμ)?\s*(?:-|–|to|εως|ως|μεχρι)\s*(\d{1,2})[:.](\d{2})\s*(am|pm|πμ|μμ)?'.$end.'/u';
            $clock = '/'.$edge.'(?:(?:at|στισ|στις|τισ|τις|@)\s*)?(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm|πμ|μμ)'.$end.'/u';
            $hours = '/'.$edge.'(?:(?:at|from|στισ|στις|τισ|τις|απο|@)\s*)?(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm|πμ|μμ)?\s*(?:-|–|to|εωσ|εως|μεχρι)\s*(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm|πμ|μμ)?'.$end.'/u';
            $plain = '/'.$edge.'(?:at|στισ|στις|τισ|τις|@)\s*(\d{1,2})(?:[:.](\d{2}))?'.$end.'/u';
            $bare = '/'.$edge.'(\d{1,2}):(\d{2})'.$end.'/u';

            if (preg_match($range, $text, $m, PREG_OFFSET_CAPTURE)) {
                $a = self::hhmm((int) $m[1][0], (int) $m[2][0], $m[3][0] ?? '');
                $b = self::hhmm((int) $m[4][0], (int) $m[5][0], $m[6][0] ?? ($m[3][0] ?? ''));
                if ($a && $b) {
                    [$time, $until] = [$a, $b];
                    $cut[] = [$m[0][1], strlen($m[0][0])];
                }
            }
            if ($loose && $time === null && preg_match($hours, $text, $m, PREG_OFFSET_CAPTURE)) {
                $meridiem = $m[3][0] ?? '';
                $a = self::hhmm((int) $m[1][0], (int) (($m[2][0] ?? '') !== '' ? $m[2][0] : 0), $meridiem !== '' ? $meridiem : ($m[6][0] ?? ''), true);
                $b = self::hhmm((int) $m[4][0], (int) (($m[5][0] ?? '') !== '' ? $m[5][0] : 0), ($m[6][0] ?? '') !== '' ? $m[6][0] : $meridiem, true);
                if ($a && $b && $b > $a) {
                    [$time, $until] = [$a, $b];
                    $cut[] = [$m[0][1], strlen($m[0][0])];
                }
            }
            foreach ($time === null ? [$clock, $plain, $bare] : [] as $pattern) {
                if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                    $found = self::hhmm((int) $m[1][0], (int) (($m[2][0] ?? '') !== '' ? $m[2][0] : 0), $m[3][0] ?? '', true);
                    if ($found) {
                        $time = $found;
                        $cut[] = [$m[0][1], strlen($m[0][0])];
                        break;
                    }
                }
            }

            // a day: today, tomorrow, the day after tomorrow, tonight, a weekday (next …), "next week"
            $words = [
                'today' => 0, 'tonight' => 0, 'σημερα' => 0, 'tomorrow' => 1, 'tmrw' => 1, 'αυριο' => 1, 'μεθαυριο' => 2,
            ];
            foreach ($words as $word => $plus) {
                if (preg_match('/'.$edge.preg_quote($word, '/').$end.'/u', $text, $m, PREG_OFFSET_CAPTURE)) {
                    $date = $now->addDays($plus)->format('Y-m-d');
                    $cut[] = [$m[0][1], strlen($m[0][0])];
                    if ($word === 'tonight' && $time === null) {
                        $time = '20:00';
                    }
                    break;
                }
            }
            if ($date === null) {
                $full = implode('|', array_map(fn ($d) => preg_quote($d, '/'), array_keys(self::DAYS)));
                $short = implode('|', array_map(fn ($d) => preg_quote($d, '/'), array_keys(self::SHORT_DAYS)));
                $article = '(?:next|on|την|τη|το|τον|στην|στη)';
                if (preg_match('/'.$edge.'(?:'.$article.'\s+)?('.$full.')'.$end.'/u', $text, $m, PREG_OFFSET_CAPTURE)) {
                    $iso = self::DAYS[$m[1][0]];
                } elseif (preg_match('/'.$edge.$article.'\s+('.$short.')\.?'.$end.'/u', $text, $m, PREG_OFFSET_CAPTURE)) {
                    $iso = self::SHORT_DAYS[$m[1][0]];
                }
                if (isset($iso)) {
                    $plus = ($iso - (int) $now->format('N') + 7) % 7 ?: 7; // always the coming one
                    $date = $now->addDays($plus)->format('Y-m-d');
                    $cut[] = [$m[0][1], strlen($m[0][0])];
                }
            }
            if ($date === null && preg_match('/'.$edge.'(?:next week|την επομενη εβδομαδα|επομενη εβδομαδα)'.$end.'/u', $text, $m, PREG_OFFSET_CAPTURE)) {
                $date = $now->next('Monday')->format('Y-m-d');
                $cut[] = [$m[0][1], strlen($m[0][0])];
            }
            // 24/12 or 24/12/2026, 2026-12-24
            if ($date === null && preg_match('/'.$edge.'(\d{4})-(\d{2})-(\d{2})'.$end.'/u', $text, $m, PREG_OFFSET_CAPTURE) && checkdate((int) $m[2][0], (int) $m[3][0], (int) $m[1][0])) {
                $date = sprintf('%04d-%02d-%02d', $m[1][0], $m[2][0], $m[3][0]);
                $cut[] = [$m[0][1], strlen($m[0][0])];
            } elseif ($date === null && preg_match('/'.$edge.'(\d{1,2})[\/.](\d{1,2})(?:[\/.](\d{2,4}))?'.$end.'/u', $text, $m, PREG_OFFSET_CAPTURE)) {
                $d = (int) $m[1][0];
                $mo = (int) $m[2][0];
                $y = isset($m[3]) && $m[3][0] !== '' ? (int) $m[3][0] : (int) $now->format('Y');
                $y = $y < 100 ? 2000 + $y : $y;
                if (checkdate($mo, $d, $y)) {
                    $candidate = CarbonImmutable::create($y, $mo, $d, 0, 0, 0, $now->getTimezone());
                    if (! isset($m[3]) && $candidate->lt($now->startOfDay())) {
                        $candidate = $candidate->addYear(); // "24/12" typed on 30 December means next year
                    }
                    $date = $candidate->format('Y-m-d');
                    $cut[] = [$m[0][1], strlen($m[0][0])];
                }
            }
        }

        // The words that pointed at the date or time ("at", "on", "στις") are left over: drop a dangling one at the edges.
        $clean = self::remove($original, $text, $cut);
        $clean = trim(preg_replace('/\s+/u', ' ', $clean));
        $clean = trim(preg_replace('/^(?:at|on|by|until|στισ|στις|τισ|τις)\s+|\s+(?:at|on|by|στισ|στις|τισ|τις|την|τη|το)$/iu', '', $clean));

        return ['text' => $clean, 'date' => $date, 'time' => $time, 'until' => $until, 'relative' => $relative];
    }

    /** Cut the recognised pieces out of the original text. Positions come from the folded copy: folding keeps every letter one-for-one in length only for ASCII, so map them by character instead. */
    private static function remove(string $original, string $folded, array $cuts): string
    {
        if ($cuts === []) {
            return $original;
        }
        // Convert byte offsets in the folded text into character offsets, then cut the same characters from the original.
        $chars = array_map(fn ($c) => [mb_strlen(substr($folded, 0, $c[0])), mb_strlen(substr($folded, $c[0], $c[1]))], $cuts);
        usort($chars, fn ($a, $b) => $b[0] <=> $a[0]);
        $out = $original;
        foreach ($chars as [$start, $length]) {
            $out = mb_substr($out, 0, $start).' '.mb_substr($out, $start + $length);
        }

        return $out;
    }

    /** @param  bool  $office  "at 3" with no am/pm means 15:00: 1 to 6 are read as afternoon hours */
    private static function hhmm(int $h, int $m, string $meridiem = '', bool $office = false): ?string
    {
        if ($meridiem === '' && $office && $h >= 1 && $h <= 6) {
            $h += 12;
        }
        if ($meridiem !== '') {
            if ($h < 1 || $h > 12) {
                return null;
            }
            $pm = in_array($meridiem, ['pm', 'μμ'], true);
            $h = $h % 12 + ($pm ? 12 : 0);
        }

        return $h > 23 || $m > 59 ? null : sprintf('%02d:%02d', $h, $m);
    }
}
