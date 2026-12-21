<?php

namespace Tests\Feature;

use App\Livewire\Rooms\Door;
use App\Livewire\Rooms\Manage;
use App\Livewire\Rooms\Mine;
use App\Livewire\Rooms\Stickers;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\Health\SchedulerHealth;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\CheckIns;
use App\Services\Rooms\Zone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Rooms that ask for check-in: a sticker on the door, a grace period, and the room given back when nobody came. */
class RoomCheckInTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
        $this->room()->update(['checkin_minutes' => 15]);
    }

    private function at(string $hhmm): void
    {
        $this->travelTo(Zone::utc('2026-12-14', $hhmm));
    }

    private function booker(): User
    {
        return $this->makeUser(['employee'], ['locale' => 'en', 'name' => 'Booking Betty']);
    }

    /** A booking 10:00–11:00 local in room 2A, made at 09:00 (so on time). */
    private function booking(?User $who = null, array $over = []): Booking
    {
        $this->at('09:00');

        return app(Bookings::class)->create($who ?? $this->booker(), $this->input($this->room('room-2a'), $over + ['date' => '2026-12-14', 'start' => '10:00', 'end' => '11:00', 'title' => 'Route planning']))->first();
    }

    private function checkIns(): CheckIns
    {
        return app(CheckIns::class);
    }

    // ── Checking in ───────────────────────────────────────────────────────────────────

    public function test_a_room_that_does_not_ask_never_releases_anything(): void
    {
        $this->room()->update(['checkin_minutes' => 0]);
        $booking = $this->booking();
        $this->at('10:45');

        $this->assertNull($booking->fresh('room')->checkInDeadline());
        $this->assertSame(['reminded' => 0, 'released' => 0], $this->checkIns()->runDue());
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_check_in_opens_ten_minutes_before_the_start_and_records_who(): void
    {
        $booker = $this->booker();
        $booking = $this->booking($booker);

        $this->at('09:49');
        try {
            $this->checkIns()->checkIn($booker, $booking);
            $this->fail('too early');
        } catch (BookingException $e) {
            $this->assertStringContainsString('10 minutes before', $e->getMessage());
        }

        $this->at('09:50');
        $done = $this->checkIns()->checkIn($booker, $booking);
        $this->assertSame($booker->id, $done->checked_in_by);
        $this->assertNotNull($done->checked_in_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'booking.checked_in', 'actor_user_id' => $booker->id]);

        $this->at('09:55');
        $again = $this->checkIns()->checkIn($this->makeUser(['employee']), $booking->fresh()); // somebody else, later: nothing changes
        $this->assertSame($booker->id, $again->checked_in_by);
        $this->assertSame(1, AuditLog::where('action', 'booking.checked_in')->count());
    }

    public function test_after_the_meeting_it_is_too_late(): void
    {
        $booker = $this->booker();
        $booking = $this->booking($booker);
        $this->at('11:01');
        $this->expectException(BookingException::class);
        $this->checkIns()->checkIn($booker, $booking);
    }

    public function test_whoever_may_book_the_room_can_check_in_but_nobody_else(): void
    {
        $booking = $this->booking();
        $this->at('09:55');

        $this->assertTrue($this->checkIns()->canCheckIn($this->makeUser(['employee']), $booking), 'a colleague who gets there first');
        $this->assertFalse($this->checkIns()->canCheckIn($this->makeUser(['auditor']), $booking), 'read-only people cannot');
        $this->assertFalse($this->checkIns()->canCheckIn(null, $booking));
        $gone = $this->makeUser(['employee'], ['is_active' => false]);
        $this->expectException(AuthorizationException::class);
        $this->checkIns()->checkIn($gone, $booking);
    }

    public function test_a_booking_that_waits_for_approval_cannot_be_checked_in(): void
    {
        $this->room()->update(['requires_approval' => true]);
        $booker = $this->booker();
        $booking = $this->booking($booker);
        $this->assertSame('tentative', $booking->status);
        $this->at('10:05');

        $this->assertNull($booking->fresh('room')->checkInDeadline());
        $this->assertSame(['reminded' => 0, 'released' => 0], $this->checkIns()->runDue());
        $this->expectException(BookingException::class);
        $this->checkIns()->checkIn($booker, $booking);
    }

    // ── Releasing ─────────────────────────────────────────────────────────────────────

    public function test_nobody_came_so_the_room_is_reminded_then_released_and_free_again(): void
    {
        $booker = $this->booker();
        $booking = $this->booking($booker);

        $this->at('09:59');
        $this->assertSame(['reminded' => 0, 'released' => 0], $this->checkIns()->runDue(), 'not started yet');

        $this->at('10:00');
        $this->assertSame(['reminded' => 1, 'released' => 0], $this->checkIns()->runDue());
        $note = $booker->notifications()->firstOrFail();
        $this->assertSame('checkin_reminder', $note->data['kind']);
        $this->assertStringContainsString('10:15', $note->data['body']);
        $this->at('10:07');
        $this->assertSame(['reminded' => 0, 'released' => 0], $this->checkIns()->runDue(), 'one reminder only');

        $this->at('10:15');
        $this->assertSame(['reminded' => 0, 'released' => 1], $this->checkIns()->runDue());
        $fresh = $booking->fresh();
        $this->assertSame(['cancelled'], [$fresh->status]);
        $this->assertNotNull($fresh->released_at);
        $this->assertSame(2, $booker->notifications()->count());
        $this->assertSame('booking_released', $booker->notifications()->latest()->first()->data['kind'] ?? $booker->notifications->last()->data['kind']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'booking.released']);

        // the room can be booked by somebody else for the rest of the hour
        $other = app(Bookings::class)->create($this->makeUser(), $this->input($this->room('room-2a'), ['date' => '2026-12-14', 'start' => '10:30', 'end' => '11:00', 'title' => 'Quick call']));
        $this->assertCount(1, $other);
        $this->assertSame(['reminded' => 0, 'released' => 0], $this->checkIns()->runDue(), 'a released booking is not released twice');
    }

    public function test_a_checked_in_meeting_keeps_its_room(): void
    {
        $booker = $this->booker();
        $booking = $this->booking($booker);
        $this->at('10:03');
        $this->checkIns()->checkIn($booker, $booking);

        $this->at('10:40');
        $this->assertSame(['reminded' => 0, 'released' => 0], $this->checkIns()->runDue());
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_a_booking_made_after_the_start_gets_its_grace_from_when_it_was_made(): void
    {
        $this->at('10:20');
        $late = app(Bookings::class)->create($this->booker(), $this->input($this->room('room-2a'), ['date' => '2026-12-14', 'start' => '10:00', 'end' => '11:00', 'title' => 'Started already']));
        $booking = $late->first();
        $booking->forceFill(['created_at' => now()])->save();

        $this->at('10:34');
        $this->assertSame(0, $this->checkIns()->runDue()['released']);
        $this->at('10:35');
        $this->assertSame(1, $this->checkIns()->runDue()['released']);
    }

    public function test_a_released_occurrence_of_a_series_stays_released(): void
    {
        $booker = $this->booker();
        $this->at('09:00');
        $made = app(Bookings::class)->create($booker, $this->input($this->room('room-2a'), [
            'date' => '2026-12-14', 'start' => '10:00', 'end' => '11:00', 'title' => 'Weekly', 'repeat' => ['freq' => 'weekly', 'interval' => 1, 'count' => 3],
        ]));
        $first = $made->first();
        $this->assertNotNull($first->series_id);

        $this->at('10:16');
        $this->checkIns()->runDue();

        $this->assertTrue((bool) $first->fresh()->series_exception);
        $this->assertSame('cancelled', $first->fresh()->status);
        $this->assertSame('confirmed', Booking::where('series_id', $first->series_id)->where('id', '!=', $first->id)->orderBy('starts_at')->value('status'), 'the next weeks are untouched');
    }

    public function test_the_command_and_the_schedule(): void
    {
        $this->booking();
        $this->at('10:30');
        $this->artisan('rooms:release-no-shows')->expectsOutputToContain('released 1')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'rooms:release-no-shows'));
        $this->assertNotNull($event);
        $this->assertArrayHasKey('rooms:release-no-shows', SchedulerHealth::TASKS);
        $state = fn () => collect(app(SchedulerHealth::class)->tasks())->firstWhere('task', 'rooms:release-no-shows')['state'];
        $this->assertNotSame('off', $state());
        Room::query()->update(['checkin_minutes' => 0]);
        $this->assertSame('off', $state(), 'no room asks for check-in: the job is not needed');
    }

    // ── The door ──────────────────────────────────────────────────────────────────────

    public function test_the_door_page_checks_the_booker_in_and_says_so(): void
    {
        $booker = $this->booker();
        $booking = $this->booking($booker);
        $this->at('09:58');
        $token = $this->room()->doorToken();

        Livewire::actingAs($booker)->test(Door::class, ['token' => $token])
            ->assertSee('Room 2nd floor 2A')->assertSee('Route planning')->assertSee('Check in')
            ->call('checkIn', $booking->id)->assertSee('Checked in. Enjoy the meeting.')->assertSee('Checked in at 09:58');
        $this->assertNotNull($booking->fresh()->checked_in_at);
    }

    public function test_the_door_page_for_a_guest_asks_to_sign_in_and_hides_titles(): void
    {
        $this->booking();
        $this->at('10:02');

        $this->withSession(['locale' => 'en'])->get('/r/'.$this->room()->doorToken())->assertOk()->assertSee('Sign in to check in')->assertDontSee('Route planning');
        $this->get('/r/'.str_repeat('a', 16))->assertNotFound();
        $this->get('/r/short')->assertNotFound();
    }

    public function test_a_colleague_without_the_right_to_see_titles_sees_the_time_only(): void
    {
        $this->booking();
        $this->at('10:02');
        $auditor = $this->makeUser(['auditor']);

        Livewire::actingAs($auditor)->test(Door::class, ['token' => $this->room()->doorToken()])
            ->assertSee('10:00 – 11:00')->assertDontSee('Check in')->assertSee('Only people who may book');
    }

    public function test_scanning_a_free_room_lets_you_take_it_from_now(): void
    {
        $me = $this->booker();
        $this->at('10:12');
        $token = $this->room()->doorToken();

        $page = Livewire::actingAs($me)->test(Door::class, ['token' => $token])->assertSee('Free now')->assertSee('30 minutes')->assertSee('60 minutes');
        $page->call('walkUp', 30)->assertSee('The room is yours until 10:30.');

        $booking = Booking::where('title', 'Walk-in')->firstOrFail();
        $this->assertSame([$me->id, '10:00'], [$booking->user_id, $booking->localStart()->format('H:i')], 'from the start of the slot we are in');
        $this->assertNotNull($booking->checked_in_at, 'it needs no check-in: the person is there');

        Livewire::actingAs($this->makeUser())->test(Door::class, ['token' => $token])->assertSee('In use now');
    }

    public function test_the_walk_in_offers_only_what_fits_before_the_next_meeting(): void
    {
        $this->room()->update(['slot_minutes' => 15]);
        $this->booking(null, ['start' => '10:45', 'end' => '11:30', 'title' => 'Later']);
        $this->at('10:12');

        $this->assertSame([30], $this->checkIns()->walkUpOptions($this->room()), 'free for 33 minutes: one 30-minute slot');
        $this->room()->update(['min_notice_minutes' => 30]);
        $this->assertSame([], $this->checkIns()->walkUpOptions($this->room()), 'a room that needs notice cannot be taken on the spot');
        $this->assertSame([30], $this->checkIns()->walkUpOptions($this->room()->fresh(), $this->makeUser(['admin'])), 'unless you manage it');
        $this->room()->update(['min_notice_minutes' => 0, 'open_time' => '07:00', 'close_time' => '10:30', 'slot_minutes' => 30]);
        $this->assertSame([], $this->checkIns()->walkUpOptions($this->room()->fresh()), 'closing in 18 minutes');
        $this->at('06:00');
        $this->assertSame(0, $this->checkIns()->freeMinutes($this->room()->fresh()), 'closed');
    }

    // ── Stickers, the displays and the lists ──────────────────────────────────────────

    public function test_the_sticker_page_is_for_room_managers_and_a_new_code_retires_the_old_one(): void
    {
        $this->actingAs($this->makeUser())->get('/rooms/stickers')->assertForbidden();
        app()->setLocale('en'); // the request above set the language of its person
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $old = $this->room()->doorToken();

        Livewire::actingAs($admin)->test(Stickers::class)->assertSee('Door stickers')->assertSee('Room 2nd floor 2A')->assertSee('class="qr"', false)->assertSee('Check-in: 15 min')
            ->call('rotate', $this->room()->id)->assertDispatched('toast');
        $new = $this->room()->fresh()->door_token;

        $this->assertNotSame($old, $new);
        $this->get('/r/'.$old)->assertNotFound();
        $this->get('/r/'.$new)->assertOk();
    }

    public function test_the_tablet_at_the_door_shows_the_sticker_and_the_wait(): void
    {
        $this->booking();
        $this->at('10:05');
        $this->withSession(['locale' => 'en'])->get($this->room()->displayUrl())->assertOk()->assertSee('Scan to check in')->assertSee('Waiting for check-in until 10:15')->assertSee('class="qr"', false);

        $this->room()->update(['checkin_minutes' => 0]);
        $this->withSession(['locale' => 'en'])->get($this->room()->fresh()->displayUrl())->assertOk()->assertDontSee('Scan to check in');
    }

    public function test_my_bookings_offers_the_button(): void
    {
        $booker = $this->booker();
        $booking = $this->booking($booker);
        $this->at('09:55');

        Livewire::actingAs($booker)->test(Mine::class)->assertSee('Check in')->call('checkIn', $booking->id)->assertDispatched('toast')->assertSee('Checked in');
        $this->assertNotNull($booking->fresh()->checked_in_at);
    }

    public function test_the_room_form_and_the_pack_carry_the_setting(): void
    {
        $admin = $this->makeUser(['admin']);
        $room = $this->room();

        Livewire::actingAs($admin)->test(Manage::class)->call('editRoom', $room->id)->assertSet('f.checkin_minutes', 15)
            ->set('f.checkin_minutes', 20)->call('saveRoom')->assertHasNoErrors();
        $this->assertSame(20, $room->fresh()->checkin_minutes);
        Livewire::actingAs($admin)->test(Manage::class)->call('editRoom', $room->id)->set('f.checkin_minutes', 7)->call('saveRoom')->assertHasErrors('f.checkin_minutes');

        $slug = 'zz-checkin-test';
        File::deleteDirectory(base_path('packs/'.$slug));
        $this->artisan('pack:new', ['slug' => $slug, '--name' => 'Zed', '--admin-email' => 'zed@zed.test', '--admin-name' => 'Zed Admin'])->assertSuccessful();
        try {
            $rooms = base_path('packs/'.$slug.'/rooms.yaml');
            file_put_contents($rooms, str_replace('capacity: 8', "capacity: 8\n        checkin_minutes: 7", (string) file_get_contents($rooms)));
            $this->artisan('pack:install', ['path' => base_path('packs/'.$slug), '--validate-only' => true])->expectsOutputToContain('checkin_minutes must be one of')->assertFailed();

            file_put_contents($rooms, str_replace('checkin_minutes: 7', 'checkin_minutes: 15', (string) file_get_contents($rooms)));
            $this->artisan('pack:install', ['path' => base_path('packs/'.$slug)])->assertSuccessful();
            $this->assertSame(15, Room::where('key', 'meeting-1')->value('checkin_minutes'));
        } finally {
            File::deleteDirectory(base_path('packs/'.$slug));
        }
    }
}
