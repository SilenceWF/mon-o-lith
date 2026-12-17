<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Room;
use App\Services\Rooms\Availability;
use App\Services\Rooms\Bookings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomsAvailabilityTest extends TestCase
{
    use RefreshDatabase, RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
    }

    private function book(string $date, string $start, string $end, ?Room $room = null, array $over = []): Booking
    {
        return app(Bookings::class)->create($this->makeUser(['admin']), $this->input($room, ['date' => $date, 'start' => $start, 'end' => $end] + $over))->first();
    }

    public function test_busy_blocks_carry_no_titles_descriptions_or_people(): void
    {
        $this->book('2026-12-15', '10:00', '11:00', null, ['title' => 'Layoffs briefing', 'description' => 'Very secret']);
        $room = $this->room();

        $blocks = app(Availability::class)->busy([$room->id], CarbonImmutable::parse('2026-12-15 00:00', 'UTC'), CarbonImmutable::parse('2026-12-16 00:00', 'UTC'));

        $this->assertSame(['start', 'end', 'tentative'], array_keys($blocks[$room->id][0]));
        $this->assertStringNotContainsString('Layoffs', json_encode($blocks));
        $this->assertStringNotContainsString('secret', json_encode($blocks));
    }

    public function test_status_free_busy_and_back_to_back_bookings_count_as_one_stretch(): void
    {
        $room = $this->room();
        $this->travelTo(Carbon::parse('2026-12-15 08:15:00', 'UTC')); // 10:15 Athens
        $this->book('2026-12-15', '10:00', '11:00');
        $this->book('2026-12-15', '11:00', '12:00');
        $this->book('2026-12-15', '14:00', '15:00');
        $other = $this->room('room-0a');

        $status = app(Availability::class)->statuses(collect([$room, $other]));

        $this->assertSame('busy', $status[$room->id]['state']);
        $this->assertSame('12:00', local_dt($status[$room->id]['until'], 'H:i'));
        $this->assertSame('14:00', local_dt($status[$room->id]['next']['start'], 'H:i'));
        $this->assertSame('free', $status[$other->id]['state']);
        $this->assertSame('19:00', local_dt($status[$other->id]['until'], 'H:i'), 'free until closing time');
    }

    public function test_status_free_until_the_next_booking_and_closed_outside_opening_hours(): void
    {
        $room = $this->room();
        $this->travelTo(Carbon::parse('2026-12-15 07:00:00', 'UTC')); // 09:00
        $this->book('2026-12-15', '13:00', '14:00');
        $free = app(Availability::class)->statuses(collect([$room]))[$room->id];
        $this->assertSame('free', $free['state']);
        $this->assertSame('13:00', local_dt($free['until'], 'H:i'));

        $this->travelTo(Carbon::parse('2026-12-15 04:00:00', 'UTC')); // 06:00, before opening
        $closed = app(Availability::class)->statuses(collect([$room]))[$room->id];
        $this->assertSame('closed', $closed['state']);
        $this->assertSame('07:00', local_dt($closed['until'], 'H:i'));

        $this->travelTo(Carbon::parse('2026-12-15 18:00:00', 'UTC')); // 20:00, after closing
        $this->assertSame('closed', app(Availability::class)->statuses(collect([$room]))[$room->id]['state']);
    }

    public function test_cancelled_bookings_do_not_make_a_room_busy(): void
    {
        $room = $this->room();
        $this->travelTo(Carbon::parse('2026-12-15 08:15:00', 'UTC'));
        $b = $this->book('2026-12-15', '10:00', '11:00');
        app(Bookings::class)->cancel($b->owner, $b);

        $this->assertSame('free', app(Availability::class)->statuses(collect([$room]))[$room->id]['state']);
    }

    public function test_find_a_room_filters_by_time_capacity_equipment_and_rules(): void
    {
        $this->book('2026-12-15', '10:00', '11:00', $this->room('room-2a'));
        $find = fn (string $s, string $e, ?int $cap = null, array $eq = []) => app(Availability::class)
            ->free(CarbonImmutable::parse("2026-12-15 $s", 'Europe/Athens')->utc(), CarbonImmutable::parse("2026-12-15 $e", 'Europe/Athens')->utc(), $cap, $eq)
            ->pluck('key')->sort()->values()->all();

        $this->assertSame(['room-0a', 'room-0b'], array_values(array_diff($find('10:00', '11:00'), ['boardroom'])), 'room 2A is taken');
        $this->assertContains('room-2a', $find('11:00', '12:00'), 'touching is free');
        $this->assertSame(['boardroom', 'room-2a'], $find('13:00', '14:00', 11), 'capacity 11 or more');
        $this->assertSame(['room-2a'], $find('13:00', '14:00', null, ['video-conference', 'whiteboard']), 'every item needed');
        $this->assertSame([], $find('05:00', '06:00'), 'nobody is open then');
    }

    public function test_the_day_view_reads_a_fixed_number_of_queries_however_many_bookings_there_are(): void
    {
        $rooms = Room::with('blockedTypes')->orderBy('id')->get();
        $count = function () use ($rooms): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(Availability::class)->details($rooms, CarbonImmutable::parse('2026-12-15 00:00', 'UTC'), CarbonImmutable::parse('2026-12-16 00:00', 'UTC'));
            app(Availability::class)->busy($rooms, CarbonImmutable::parse('2026-12-15 00:00', 'UTC'), CarbonImmutable::parse('2026-12-16 00:00', 'UTC'));
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->book('2026-12-15', '10:00', '11:00', $this->room('room-2a'));
        $few = $count();
        foreach (['07:00', '08:00', '09:00', '11:00', '12:00', '13:00', '14:00', '15:00'] as $i => $start) {
            foreach (['room-2a', 'room-0a', 'room-0b'] as $key) {
                if ($key === 'room-2a' && $start === '10:00') {
                    continue;
                }
                $this->book('2026-12-15', $start, sprintf('%02d:%02d', (int) substr($start, 0, 2), 30), $this->room($key), ['title' => "Meeting $i $key"]);
            }
        }
        $this->assertGreaterThan(20, Booking::count());

        $this->assertSame($few, $count());
    }
}
