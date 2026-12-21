<?php

namespace App\Livewire\Rooms;

use App\Models\Booking;
use App\Models\Room;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\CheckIns;
use App\Services\Rooms\Zone;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * What the QR sticker on the door opens. Signed in: check in to the meeting that is on (or about to start) in this room, or, when the
 * room is free, book it from now ("walk-in"). Guests are asked to sign in and come back. The code on the sticker is secret and can be
 * replaced (Rooms → Stickers), so a page that was shared stops working.
 */
class Door extends Component
{
    #[Locked]
    public string $token = '';

    public ?string $message = null;

    public ?string $problem = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->room(); // 404 for a code that is not (or no longer) on any door
    }

    private function room(): Room
    {
        abort_if($this->token === '' || strlen($this->token) > 40, 404);

        return Room::active()->where('door_token', $this->token)->with('area')->firstOrFail();
    }

    public function checkIn(int $bookingId, CheckIns $checkIns): void
    {
        $this->reset('message', 'problem');
        $booking = Booking::where('room_id', $this->room()->id)->findOrFail($bookingId);
        try {
            $checkIns->checkIn(auth()->user() ?? abort(401), $booking);
            $this->message = __('rooms.checkin.done');
        } catch (BookingException $e) {
            $this->problem = $e->getMessage();
        } catch (AuthorizationException) {
            $this->problem = __('rooms.checkin.door.not_allowed');
        }
    }

    public function walkUp(int $minutes, CheckIns $checkIns): void
    {
        $this->reset('message', 'problem');
        try {
            $booking = $checkIns->walkUp(auth()->user() ?? abort(401), $this->room(), $minutes);
            $this->message = __('rooms.checkin.door.booked', ['until' => $booking->localEnd()->format('H:i')]);
        } catch (BookingException $e) {
            $this->problem = $e->getMessage();
        } catch (AuthorizationException) {
            $this->problem = __('rooms.checkin.door.not_allowed');
        }
    }

    public function render(CheckIns $checkIns, Bookings $bookings)
    {
        $room = $this->room();
        $me = auth()->user();
        $current = $checkIns->current($room);
        $free = $current ? 0 : $checkIns->freeMinutes($room);
        $next = Booking::holding()->where('room_id', $room->id)->where('starts_at', '>', now())->when($current, fn ($q) => $q->where('starts_at', '>=', $current->ends_at))->orderBy('starts_at')->first();
        $local = Zone::now();
        $closed = ! $current && $free === 0 && ($local->hour * 60 + $local->minute < $room->openMinutes() || $local->hour * 60 + $local->minute >= $room->closeMinutes());

        return view('livewire.rooms.door', [
            'room' => $room, 'me' => $me, 'current' => $current, 'next' => $next, 'free' => $free, 'closed' => $closed,
            'canBook' => $me && $bookings->canBook($me, $room),
            'canSee' => fn (?Booking $b) => $b && $me && $bookings->canView($me, $b),
            'mayCheckIn' => $current && $me && $checkIns->canCheckIn($me, $current),
            'windowOpen' => $current && $checkIns->windowOpen($current),
            'deadline' => $current?->checkInDeadline(),
            'options' => $me && ! $current ? $checkIns->walkUpOptions($room, $me) : [],
        ])->title($room->label());
    }
}
