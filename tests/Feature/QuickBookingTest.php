<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Role;
use App\Models\User;
use App\Models\Visitor;
use App\Services\QuickActions\When;
use App\Services\Rooms\Bookings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Booking a room and expecting a visitor from the ⌘K box. */
class QuickBookingTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
    }

    private function me(array $roles = ['employee']): User
    {
        return $this->makeUser($roles, ['locale' => 'en', 'name' => 'Quick Quentin']);
    }

    private function ask(User $user, string $line): array
    {
        return $this->actingAs($user)->getJson('/palette/actions?q='.urlencode($line))->assertOk()->json('actions');
    }

    private function ids(User $user, string $line): array
    {
        return array_column($this->ask($user, $line), 'id');
    }

    private function choose(string $line, string $id)
    {
        return $this->postJson('/palette/run', ['q' => $line, 'id' => $id]);
    }

    // ── The time words ────────────────────────────────────────────────────────────────

    public function test_bare_hour_ranges_are_read_only_when_asked_for(): void
    {
        $now = CarbonImmutable::create(2026, 12, 14, 9, 0, 0, 'Europe/Athens');
        $parsed = When::parse('0A 10-11', $now, true);
        $this->assertSame(['10:00', '11:00', '0A'], [$parsed['time'], $parsed['until'], $parsed['text']]);
        $this->assertSame(['09:00', '17:00'], [When::parse('9-5', $now, true)['time'], When::parse('9-5', $now, true)['until']]);
        $this->assertSame(['14:00', '15:00'], [When::parse('2 to 3', $now, true)['time'], When::parse('2 to 3', $now, true)['until']], 'one to six means the afternoon');
        $this->assertSame(['11:00', '13:00'], [When::parse('11-1', $now, true)['time'], When::parse('11-1', $now, true)['until']]);
        $this->assertNull(When::parse('buy 2-3 liters', $now)['time'], 'in a to-do it is just text');
    }

    // ── Booking ───────────────────────────────────────────────────────────────────────

    public function test_a_room_is_found_by_part_of_its_name_and_booked_with_the_rest_as_title(): void
    {
        $me = $this->me();
        $line = 'book 0A tomorrow 10-11 budget review';

        $actions = $this->ask($me, $line);
        $this->assertSame(['book:'.$this->room('room-0a')->id], array_column($actions, 'id'));
        $this->assertSame('Book Entrance room 0A (small): budget review', $actions[0]['label']);
        $this->assertSame('tomorrow · 10:00–11:00', $actions[0]['hint']);
        $this->assertTrue($actions[0]['run']);
        $this->assertSame(0, Booking::count(), 'asking books nothing');

        $this->choose($line, $actions[0]['id'])->assertOk()->assertJsonPath('message', 'Booked Entrance room 0A (small), tomorrow · 10:00–11:00');
        $booking = Booking::firstOrFail();
        $this->assertSame(['budget review', $me->id, Booking::CONFIRMED], [$booking->title, $booking->user_id, $booking->status]);
        $this->assertSame('2026-12-15 10:00', $booking->localStart()->format('Y-m-d H:i'));
        $this->assertSame('11:00', $booking->localEnd()->format('H:i'));
    }

    public function test_without_a_title_it_is_a_meeting_and_without_an_end_it_lasts_an_hour(): void
    {
        $me = $this->me();
        $actions = $this->ask($me, 'book 2a friday 15:00');

        $this->assertSame('Book Room 2nd floor 2A: Meeting', $actions[0]['label']);
        $this->assertStringEndsWith('15:00–16:00', $actions[0]['hint']);
        $this->choose('book 2a friday 15:00', $actions[0]['id'])->assertOk();
        $this->assertSame('Meeting', Booking::firstOrFail()->title);
    }

    public function test_a_room_that_needs_approval_says_so_and_waits_unless_you_are_the_approver(): void
    {
        $employee = $this->me();
        $line = 'book boardroom friday 14:00-15:30 Board prep';
        $action = $this->ask($employee, $line)[0];
        $this->assertStringContainsString('needs approval', $action['hint']);

        $this->choose($line, $action['id'])->assertOk()->assertJsonPath('message', 'Requested Boardroom, Fri 18 Dec · 14:00–15:30. It waits for approval.');
        $this->assertSame(Booking::TENTATIVE, Booking::firstOrFail()->status);

        $approver = $this->makeUser([['manager', 'quality']], ['locale' => 'en']);
        $action = $this->ask($approver, 'book boardroom monday 16:00-17:00')[0];
        $this->assertStringNotContainsString('needs approval', $action['hint']);
    }

    public function test_a_taken_slot_is_not_runnable_and_offers_to_find_a_free_room(): void
    {
        $other = $this->makeUser(['employee'], ['locale' => 'en']);
        app(Bookings::class)->create($other, $this->input($this->room('room-0a'), ['title' => 'Busy', 'date' => '2026-12-15', 'start' => '10:00', 'end' => '11:00']));
        $me = $this->me();
        $line = 'book 0A tomorrow 10-11';

        $actions = $this->ask($me, $line);
        $this->assertSame([false, true], array_column($actions, 'run'));
        $this->assertStringContainsString('already booked', $actions[0]['hint']);
        $this->assertSame('room', $actions[1]['id']);
        $this->assertStringContainsString('/rooms/find?', $actions[1]['url']);
        $this->choose($line, $actions[0]['id'])->assertStatus(422);
        $this->assertSame(1, Booking::count());
    }

    public function test_a_time_is_needed_and_a_past_time_is_not_booked(): void
    {
        $me = $this->me();
        $noTime = $this->ask($me, 'book 0A tomorrow')[0];
        $this->assertFalse($noTime['run']);
        $this->assertStringContainsString('Add when', $noTime['hint']);

        $past = $this->ask($me, 'book 0A today 08:00-08:30')[0];
        $this->assertFalse($past['run']);
        $this->assertSame(0, Booking::count());

        $soonToday = $this->ask($me, 'book 0A 8:00')[0]; // already past this morning: means tomorrow
        $this->assertStringStartsWith('tomorrow', $soonToday['hint']);
    }

    public function test_several_rooms_that_fit_are_all_offered_and_an_unknown_room_offers_the_search(): void
    {
        $me = $this->me();
        $this->assertCount(2, $this->ask($me, 'book entrance tomorrow 10-11'), 'Entrance 0A and 0B');
        $this->assertSame(['room'], $this->ids($me, 'book tomorrow 14:00-15:00 planning'), 'no room named: look for a free one');
        $this->assertSame([], $this->ids($me, 'book club'), 'just a search');
        $this->assertSame([], $this->ids($me, 'book'), 'nothing after the verb');
    }

    public function test_greek_works_and_a_person_who_may_not_book_is_not_offered_it(): void
    {
        $me = $this->me();
        $greek = $this->ask($me, 'κλείσε αιθουσα 0A αύριο 10-11 σύσκεψη ομάδας');
        $this->assertSame('Book Entrance room 0A (small): σύσκεψη ομάδας', $greek[0]['label']);
        $this->choose('κλείσε αιθουσα 0A αύριο 10-11 σύσκεψη ομάδας', $greek[0]['id'])->assertOk();
        $this->assertSame('σύσκεψη ομάδας', Booking::firstOrFail()->title);

        $role = Role::create(['key' => 'nobook', 'name' => ['en' => 'No booking'], 'is_system' => false]);
        $person = $this->makeUser([], ['locale' => 'en']);
        $person->assignRole($role);
        $this->assertSame([], $this->ids($person, 'book 0A tomorrow 10-11'));
    }

    public function test_the_browser_cannot_book_a_room_the_line_does_not_name(): void
    {
        $me = $this->me();
        $this->actingAs($me);
        $this->choose('book 0A tomorrow 10-11', 'book:'.$this->room('boardroom')->id)->assertStatus(422);
        $this->choose('book 0A tomorrow 10-11', 'book:999999')->assertStatus(422);
        $this->assertSame(0, Booking::count());
    }

    // ── Visitors ──────────────────────────────────────────────────────────────────────

    public function test_a_visitor_is_read_as_a_name_a_company_and_a_time(): void
    {
        $me = $this->me();
        foreach ([
            'visitor Maria Papadopoulou from ACME tomorrow 10:00' => ['Maria Papadopoulou', 'ACME', 'tomorrow · 10:00'],
            'visitor Maria Papadopoulou, ACME Ltd 10:00' => ['Maria Papadopoulou', 'ACME Ltd', 'today · 10:00'],
            'visitor Maria Papadopoulou ACME Ltd tomorrow' => ['Maria Papadopoulou', 'ACME Ltd', 'tomorrow'],
            'visitor Maria' => ['Maria', '', 'today'],
            'επισκέπτης Μαρία Νικολάου από Globex αύριο 11:30' => ['Μαρία Νικολάου', 'Globex', 'tomorrow · 11:30'],
        ] as $line => [$name, $company, $hint]) {
            $action = $this->ask($me, $line)[0];
            $this->assertSame('visitor', $action['id'], $line);
            $this->assertStringContainsString($name, $action['label'], $line);
            $this->assertSame($company !== '', str_contains($action['label'], ' · '.$company), $line);
            $this->assertSame($hint, $action['hint'], $line);
        }
    }

    public function test_expecting_a_visitor_registers_them_for_me(): void
    {
        $me = $this->me();
        $line = 'visitor Maria Papadopoulou from ACME tomorrow 10:00';
        $this->actingAs($me);
        $this->choose($line, 'visitor')->assertOk()->assertJsonPath('message', 'Expecting Maria Papadopoulou.');

        $visitor = Visitor::firstOrFail();
        $this->assertSame(['Maria Papadopoulou', 'ACME', $me->id, '2026-12-15', '10:00'], [$visitor->name, $visitor->company, $visitor->host_id, $visitor->expected_on->format('Y-m-d'), $visitor->expected_time]);

        $this->choose('visitor Old Olaf 2026-12-01', 'visitor')->assertStatus(422); // a date in the past is refused by the visitor rules
        $this->assertSame(1, Visitor::count());
    }

    public function test_people_who_may_not_expect_visitors_are_not_offered_it(): void
    {
        $role = Role::create(['key' => 'novisit', 'name' => ['en' => 'No visitors'], 'is_system' => false]);
        $person = $this->makeUser([], ['locale' => 'en']);
        $person->assignRole($role);

        $this->assertSame([], $this->ids($person, 'visitor Maria from ACME'));
    }
}
