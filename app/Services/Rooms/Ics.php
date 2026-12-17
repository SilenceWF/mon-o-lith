<?php

namespace App\Services\Rooms;

use App\Models\Booking;
use Illuminate\Support\Collection;

/** iCalendar (RFC 5545) for bookings: opens in Outlook, Apple Calendar and Google Calendar. */
class Ics
{
    public function booking(Booking $booking, string $method = 'PUBLISH'): string
    {
        return $this->calendar(collect([$booking]), $method);
    }

    /** @param  Collection<int, Booking>  $bookings  with room.area and type loaded */
    public function calendar(Collection $bookings, string $method = 'PUBLISH'): string
    {
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//mon-o-lith//Meeting rooms//EN', 'CALSCALE:GREGORIAN', 'METHOD:'.$method,
        ];
        foreach ($bookings as $b) {
            $b->loadMissing(['room.area', 'type']);
            $place = $b->room->label().($b->room->area ? ', '.$b->room->area->label() : '');
            $description = trim(($b->type ? $b->type->label()."\n" : '').($b->description ?? ''));
            array_push($lines,
                'BEGIN:VEVENT',
                'UID:booking-'.$b->id.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'),
                'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
                'DTSTART:'.$b->starts_at->copy()->utc()->format('Ymd\THis\Z'),
                'DTEND:'.$b->ends_at->copy()->utc()->format('Ymd\THis\Z'),
                'SUMMARY:'.$this->escape($b->title),
                'LOCATION:'.$this->escape($place),
            );
            if ($description !== '') {
                $lines[] = 'DESCRIPTION:'.$this->escape($description);
            }
            array_push($lines,
                'STATUS:'.match ($b->status) {
                    Booking::TENTATIVE => 'TENTATIVE', Booking::CANCELLED, Booking::REJECTED => 'CANCELLED', default => 'CONFIRMED'
                },
                'SEQUENCE:'.(int) $b->updated_at?->timestamp,
                'END:VEVENT',
            );
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([$this, 'fold'], $lines))."\r\n";
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
    }

    /** Lines longer than 75 bytes continue on the next line after a space; never in the middle of a character. */
    private function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > ($out === '' ? 75 : 74)) {
                $out .= ($out === '' ? '' : "\r\n ").$current;
                $current = '';
            }
            $current .= $char;
        }

        return $out."\r\n ".$current;
    }
}
