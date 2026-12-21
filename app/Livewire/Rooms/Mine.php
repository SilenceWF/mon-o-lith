<?php

namespace App\Livewire\Rooms;

use App\Models\Booking;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\CheckIns;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The signed-in person's own bookings: coming up, and past (with what was cancelled or refused). */
class Mine extends Component
{
    #[Url]
    public string $tab = 'upcoming';

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'past' ? 'past' : 'upcoming';
    }

    public function checkIn(int $id, CheckIns $checkIns): void
    {
        $booking = Booking::with('room')->findOrFail($id);
        try {
            $checkIns->checkIn(auth()->user() ?? abort(401), $booking);
            $this->dispatch('toast', text: __('rooms.checkin.done'));
        } catch (BookingException $e) {
            $this->dispatch('toast', text: $e->getMessage());
        } catch (AuthorizationException) {
            $this->dispatch('toast', text: __('rooms.errors.not_allowed'));
        }
    }

    #[On('booking-saved')]
    public function refresh(): void {}

    public function render(CheckIns $checkIns)
    {
        $me = auth()->user();
        abort_unless($me, 401);

        $mine = Booking::query()->with(['room.area', 'type'])->where(fn ($q) => $q->where('user_id', $me->id)->orWhere('created_by', $me->id));
        $bookings = $this->tab === 'past'
            ? $mine->where(fn ($q) => $q->where('ends_at', '<=', now())->orWhereIn('status', [Booking::CANCELLED, Booking::REJECTED]))
                ->where('starts_at', '>', now()->subDays(60))->orderByDesc('starts_at')->limit(60)->get()
            : $mine->holding()->where('ends_at', '>', now())->orderBy('starts_at')->limit(200)->get();

        return view('livewire.rooms.mine', ['bookings' => $bookings, 'me' => $me, 'checkIns' => $checkIns])->title(__('rooms.nav.mine'));
    }
}
