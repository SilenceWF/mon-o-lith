<?php

namespace App\Livewire\Rooms;

use App\Models\Booking;
use App\Models\Room;
use App\Services\Rooms\Availability;
use App\Services\Rooms\Zone;
use Illuminate\Http\Request;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The tablet at the door. Reached through a signed link that also carries the room's secret (Room::displayUrl()), so a
 * link that was handed out can be revoked. Shows free or busy, until when, and what comes next. Meeting titles appear
 * only for rooms that allow it (display_titles). Needs no sign-in.
 */
#[Layout('livewire.rooms.display-layout')]
class Display extends Component
{
    #[Locked]
    public int $roomId = 0;

    /** The secret from the link, checked again on every refresh (locked: the browser cannot change it). */
    #[Locked]
    public string $key = '';

    public function mount(Room $room, Request $request): void
    {
        abort_unless($room->is_active && hash_equals((string) $room->display_secret, (string) $request->query('k')), 403);
        $this->roomId = $room->id;
        $this->key = (string) $request->query('k');
    }

    public function render(Availability $availability)
    {
        $room = Room::find($this->roomId);
        if (! $room || ! $room->is_active || ! hash_equals((string) $room->display_secret, $this->key)) {
            return view('livewire.rooms.display', ['room' => null]);
        }

        $status = $availability->statuses(collect([$room]))[$room->id];
        $titles = (bool) $room->display_titles;
        $current = $next = null;
        if ($titles) {
            $now = now();
            $current = Booking::where('room_id', $room->id)->holding()->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->first(['title', 'starts_at', 'ends_at']);
            $next = Booking::where('room_id', $room->id)->holding()->where('starts_at', '>', $now)->orderBy('starts_at')->first(['title', 'starts_at', 'ends_at']);
        }

        // The rest of today as busy stretches along the opening hours: no titles unless this room allows them.
        $dayStart = Zone::dayStartUtc(Zone::now()->format('Y-m-d'));
        $open = $room->openMinutes();
        $span = max(1, $room->closeMinutes() - $open);
        $bars = collect($availability->busy([$room->id], $dayStart, $dayStart->addDay())[$room->id] ?? [])->map(function ($b) use ($open, $span) {
            $s = Zone::local($b['start']);
            $e = Zone::local($b['end']);
            $from = max(0, ($s->hour * 60 + $s->minute - $open) / $span * 100);
            $to = min(100, (($e->format('H:i') === '00:00' ? 1440 : $e->hour * 60 + $e->minute) - $open) / $span * 100);

            return ['left' => round($from, 2), 'width' => round(max(0, $to - $from), 2), 'tentative' => $b['tentative']];
        })->filter(fn ($b) => $b['width'] > 0)->values()->all();

        $nowMinutes = (int) Zone::now()->format('G') * 60 + (int) Zone::now()->format('i');

        return view('livewire.rooms.display', [
            'room' => $room, 'status' => $status, 'titles' => $titles, 'current' => $current, 'next' => $next, 'bars' => $bars,
            'nowPercent' => round(min(100, max(0, ($nowMinutes - $open) / $span * 100)), 2), 'tz' => Zone::tz(),
        ]);
    }
}
