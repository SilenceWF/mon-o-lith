<?php

namespace Tests\Feature;

use App\Models\BookingType;
use App\Models\Room;
use Illuminate\Support\Carbon;

/** A fixed "now" (Monday 14 December 2026, 09:00 in Athens) and the demo company's rooms. */
trait RoomsFixtures
{
    protected function setUpRooms(): void
    {
        $this->installDemo();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00', 'UTC'));
    }

    protected function room(string $key = 'room-2a'): Room
    {
        return Room::where('key', $key)->firstOrFail();
    }

    protected function type(string $key = 'internal'): BookingType
    {
        return BookingType::where('key', $key)->firstOrFail();
    }

    /** A valid booking request for tomorrow 10:00-11:00 (local), overridable. */
    protected function input(?Room $room = null, array $over = []): array
    {
        $room ??= $this->room();

        return $over + [
            'room_id' => $room->id, 'title' => 'Weekly sync', 'date' => '2026-12-15', 'start' => '10:00', 'end' => '11:00',
            'type_id' => $this->type()->id, 'description' => 'Secret agenda', 'attendees' => 4,
        ];
    }
}
