<?php

namespace App\Livewire\Rooms;

use App\Models\Booking;
use App\Models\Room;
use App\Services\Assets\Qr;
use App\Services\Rooms\Availability;
use App\Services\Rooms\CheckIns;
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

    public function render(Availability $availability, CheckIns $checkIns, Qr $qr)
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

        // Rooms that ask for check-in show the sticker on the screen too, and say when a meeting that has not been checked in will be released.
        $door = $room->checkinOn() && $qr->available() ? $qr->svg($room->doorUrl(), 220, __('rooms.checkin.stickers.qr_alt', ['room' => $room->label()])) : null;
        $waitingUntil = null;
        if ($room->checkinOn() && ($live = $checkIns->current($room)) && $live->starts_at->isPast() && ($deadline = $live->checkInDeadline())) {
            $waitingUntil = Zone::local($deadline)->format('H:i');
        }

        // The rest of today as busy stretches along the opening hours: no titles unless this room allows them.
        $strip = $availability->dayStrip($room);

        return view('livewire.rooms.display', [
            'room' => $room, 'status' => $status, 'titles' => $titles, 'current' => $current, 'next' => $next, 'bars' => $strip['bars'],
            'nowPercent' => $strip['now'], 'tz' => Zone::tz(), 'door' => $door, 'waitingUntil' => $waitingUntil,
        ]);
    }
}
