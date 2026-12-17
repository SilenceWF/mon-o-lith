<?php

namespace App\Livewire\Rooms;

use App\Services\Rooms\Bookings;
use Livewire\Attributes\On;
use Livewire\Component;

/** Booking requests waiting for a decision, for the people who may decide on the room (department-scoped roles included). */
class Approvals extends Component
{
    #[On('booking-saved')]
    public function refresh(): void {}

    public function render(Bookings $bookings)
    {
        $me = auth()->user();
        abort_unless($me && $me->hasPermissionAnywhere('rooms.approve'), 403);

        // A repeating request is one entry, with how many occurrences wait.
        $groups = $bookings->pendingFor($me)->groupBy(fn ($b) => $b->series_id ? 's'.$b->series_id : 'b'.$b->id)
            ->map(fn ($list) => ['first' => $list->first(), 'count' => $list->count()])->values();

        return view('livewire.rooms.approvals', ['groups' => $groups])->title(__('rooms.nav.approvals'));
    }
}
