<?php

namespace Tests\Feature;

use App\Livewire\Rooms\Calendar;
use App\Models\Booking;
use App\Services\Rooms\Bookings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Drag and drop in the calendar: the browser asks the server to move one booking; the server decides. */
class RoomsMoveTest extends TestCase
{
    use RefreshDatabase, RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
    }

    private function book($who, array $over = []): Booking
    {
        return app(Bookings::class)->create($who, $this->input(null, $over + ['title' => 'Planning']))->first();
    }

    /** @return array{ok: bool, message: string} */
    private function move($who, Booking $b, ?int $room = null, string $date = '2026-12-15', string $start = '14:00', string $end = '15:00'): array
    {
        $test = Livewire::actingAs($who)->test(Calendar::class)->call('moveBooking', $b->id, $room ?? $b->room_id, $date, $start, $end);
        $test->assertOk();

        return $test->effects['returns'][0] ?? [];
    }

    public function test_the_owner_moves_their_booking_to_another_time_and_room(): void
    {
        $owner = $this->makeUser();
        $booking = $this->book($owner);
        $other = $this->room('room-0a');

        $result = $this->move($owner, $booking, $other->id, '2026-12-16', '09:00', '10:30');

        $this->assertTrue($result['ok'], $result['message'] ?? '');
        $fresh = $booking->fresh();
        $this->assertSame($other->id, $fresh->room_id);
        $this->assertSame('2026-12-16 09:00–10:30', $fresh->localStart()->format('Y-m-d H:i').'–'.$fresh->localEnd()->format('H:i'));
        $this->assertSame('Planning', $fresh->title);
        $this->assertSame('Secret agenda', $fresh->description, 'only time and room change');
    }

    public function test_a_clash_is_refused_with_a_reason_and_nothing_moves(): void
    {
        $owner = $this->makeUser();
        $this->book($this->makeUser(), ['start' => '14:00', 'end' => '15:00', 'title' => 'Taken']);
        $mine = $this->book($owner);

        $result = $this->move($owner, $mine);

        $this->assertFalse($result['ok']);
        $this->assertNotSame('', $result['message']);
        $this->assertSame('10:00', $mine->fresh()->localStart()->format('H:i'));
    }

    public function test_somebody_else_cannot_move_it(): void
    {
        $booking = $this->book($this->makeUser());

        $result = $this->move($this->makeUser(), $booking);

        $this->assertFalse($result['ok']);
        $this->assertSame('10:00', $booking->fresh()->localStart()->format('H:i'));
    }

    public function test_an_administrator_can_move_other_peoples_bookings_and_the_owner_stays(): void
    {
        $owner = $this->makeUser();
        $booking = $this->book($owner);

        $result = $this->move($this->makeUser(['admin']), $booking);

        $this->assertTrue($result['ok'], $result['message'] ?? '');
        $this->assertSame($owner->id, $booking->fresh()->user_id);
        $this->assertSame('14:00', $booking->fresh()->localStart()->format('H:i'));
    }

    public function test_one_occurrence_of_a_repeating_booking_moves_alone(): void
    {
        $owner = $this->makeUser();
        $series = app(Bookings::class)->create($owner, $this->input(null, ['repeat' => ['freq' => 'weekly', 'count' => 3]]))->values();

        $result = $this->move($owner, $series[1], null, '2026-12-22', '16:00', '17:00');

        $this->assertTrue($result['ok'], $result['message'] ?? '');
        $this->assertSame('16:00', $series[1]->fresh()->localStart()->format('H:i'));
        $this->assertTrue((bool) $series[1]->fresh()->series_exception);
        $this->assertSame('10:00', $series[0]->fresh()->localStart()->format('H:i'));
        $this->assertSame('10:00', $series[2]->fresh()->localStart()->format('H:i'));
    }

    public function test_a_booking_that_already_took_place_is_locked_for_everybody_but_room_managers(): void
    {
        $owner = $this->makeUser();
        $booking = $this->book($owner, ['date' => '2026-12-14', 'start' => '10:00', 'end' => '11:00']);
        $this->travelTo(Carbon::parse('2026-12-14 12:00:00', 'UTC')); // 14:00 in Athens: it is over

        $this->assertFalse($this->move($owner, $booking, null, '2026-12-15')['ok']);
        $this->assertTrue($this->move($this->makeUser(['admin']), $booking, null, '2026-12-15')['ok']);
    }

    public function test_a_visitor_is_asked_to_sign_in(): void
    {
        $booking = $this->book($this->makeUser());

        Livewire::test(Calendar::class)->call('moveBooking', $booking->id, $booking->room_id, '2026-12-15', '14:00', '15:00')->assertDispatched('hub:signin');

        $this->assertSame('10:00', $booking->fresh()->localStart()->format('H:i'));
    }

    public function test_only_what_the_person_may_move_is_offered_for_dragging(): void
    {
        $owner = $this->makeUser();
        $this->book($owner, ['title' => 'Mine to move']);
        $other = $this->makeUser();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00', 'UTC'));

        $this->actingAs($owner);
        $mine = Livewire::test(Calendar::class)->set('date', '2026-12-15');
        $this->assertStringContainsString('data-movable', $mine->html());

        $this->actingAs($other);
        $theirs = Livewire::test(Calendar::class)->set('date', '2026-12-15');
        $this->assertStringNotContainsString('data-movable', $theirs->html());
    }

    public function test_the_member_of_the_public_never_sees_drag_handles(): void
    {
        $this->book($this->makeUser());

        $this->assertStringNotContainsString('data-movable', Livewire::test(Calendar::class)->set('date', '2026-12-15')->html());
    }
}
