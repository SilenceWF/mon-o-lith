<?php

namespace App\Livewire\Rooms;

use App\Models\Booking;
use App\Models\Room;
use App\Services\Rooms\Availability;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\CheckIns;
use App\Services\Rooms\Zone;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Component;

/** "Rooms now" on the home page: free or busy for each room (safe for visitors) and the person's own bookings today. */
class NowWidget extends Component
{
    public function checkIn(int $id, CheckIns $checkIns): void
    {
        try {
            $checkIns->checkIn(auth()->user() ?? abort(401), Booking::with('room')->findOrFail($id));
            $this->dispatch('toast', text: __('rooms.checkin.done'));
        } catch (BookingException $e) {
            $this->dispatch('toast', text: $e->getMessage());
        } catch (AuthorizationException) {
            $this->dispatch('toast', text: __('rooms.errors.not_allowed'));
        }
    }

    public function render(Availability $availability, CheckIns $checkIns)
    {
        $rooms = Room::active()->orderBy('area_id')->orderBy('sort_order')->limit(8)->get();
        $me = auth()->user();

        $mine = collect();
        if ($me && $me->hasPermissionAnywhere('rooms.view')) {
            $start = Zone::dayStartUtc(Zone::now()->format('Y-m-d'));
            $mine = Booking::with('room:id,name,checkin_minutes')->holding()->where(fn ($q) => $q->where('user_id', $me->id)->orWhere('created_by', $me->id))
                ->overlapping($start, $start->addDay())->where('ends_at', '>', now())->orderBy('starts_at')->limit(5)->get();
        }

        return view('livewire.rooms.now-widget', [
            'rooms' => $rooms, 'statuses' => $rooms->isEmpty() ? [] : $availability->statuses($rooms), 'mine' => $mine, 'checkIns' => $checkIns,
            'poll' => live_poll(),
        ]);
    }
}
