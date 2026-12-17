<?php

namespace Tests\Feature;

use App\Events\BookingChanged;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingSeries;
use App\Models\Role;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RoomsBookingsTest extends TestCase
{
    use RefreshDatabase, RoomsFixtures;

    private Bookings $bookings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
        $this->bookings = app(Bookings::class);
    }

    private function fails(callable $fn, string $contains = ''): BookingException
    {
        try {
            $fn();
        } catch (BookingException $e) {
            $this->assertStringContainsString($contains, implode(' | ', $e->messages));

            return $e;
        }
        $this->fail('Expected a BookingException');
    }

    // ── Creating ──────────────────────────────────────────────────────────────────────

    public function test_a_booking_is_stored_in_utc_confirmed_and_audited(): void
    {
        Event::fake();
        $me = $this->makeUser();

        $made = $this->bookings->create($me, $this->input());

        $b = $made->first();
        $this->assertSame(Booking::CONFIRMED, $b->status);
        $this->assertSame('2026-12-15 08:00:00', $b->starts_at->format('Y-m-d H:i:s'), '10:00 Athens is 08:00 UTC');
        $this->assertSame($me->id, $b->user_id);
        $log = AuditLog::where('action', 'booking.created')->first();
        $this->assertSame('booking', $log->subject_type);
        $this->assertSame($b->id, $log->subject_id);
        Event::assertDispatched(BookingChanged::class, fn ($e) => $e->roomId === $b->room_id && $e->action === 'created');
    }

    public function test_overlapping_bookings_are_refused_but_touching_ones_are_fine(): void
    {
        $me = $this->makeUser();
        $this->bookings->create($me, $this->input());

        $e = $this->fails(fn () => $this->bookings->create($this->makeUser(), $this->input(null, ['start' => '10:30', 'end' => '11:30', 'title' => 'Other'])), '15/12/2026');
        $this->assertCount(1, $e->conflicts);
        $this->assertStringNotContainsString('Weekly sync', $e->getMessage(), 'a clash never names the other booking');

        $this->bookings->create($this->makeUser(), $this->input(null, ['start' => '11:00', 'end' => '12:00', 'title' => 'Right after']));
        $this->bookings->create($this->makeUser(), $this->input(null, ['start' => '09:00', 'end' => '10:00', 'title' => 'Right before']));
        $this->assertSame(3, Booking::count());
    }

    public function test_cancelled_and_rejected_bookings_free_the_room(): void
    {
        $me = $this->makeUser();
        $first = $this->bookings->create($me, $this->input())->first();
        $this->bookings->cancel($me, $first);

        $this->bookings->create($this->makeUser(), $this->input(null, ['title' => 'Takes the slot']));
        $this->assertSame(Booking::CANCELLED, $first->fresh()->status);
    }

    public function test_the_room_rules_are_enforced(): void
    {
        $me = $this->makeUser();
        $room = $this->room();
        $room->update(['max_duration_minutes' => 120, 'min_notice_minutes' => 120, 'max_advance_days' => 30, 'open_time' => '08:00', 'close_time' => '18:00']);
        $room->blockedTypes()->attach($this->type('external')->id);

        $this->fails(fn () => $this->bookings->create($me, $this->input($room, ['start' => '07:30', 'end' => '08:30'])), '08:00');
        $this->fails(fn () => $this->bookings->create($me, $this->input($room, ['start' => '17:00', 'end' => '19:00'])), '18:00');
        $this->fails(fn () => $this->bookings->create($me, $this->input($room, ['start' => '10:10', 'end' => '11:00'])), '30');
        $this->fails(fn () => $this->bookings->create($me, $this->input($room, ['start' => '10:00', 'end' => '13:00'])), '120');
        $this->fails(fn () => $this->bookings->create($me, $this->input($room, ['type_id' => $this->type('external')->id])), __('rooms.errors.type_blocked', ['type' => $this->type('external')->label()]));
        $this->fails(fn () => $this->bookings->create($me, $this->input($room, ['date' => '2027-03-01'])), '30');
        $this->fails(fn () => $this->bookings->create($me, $this->input($room, ['attendees' => 50])), '12');
        $this->fails(fn () => $this->bookings->create($me, $this->input($room, ['date' => '2026-12-14', 'start' => '09:00', 'end' => '10:00'])), '120');
        $this->assertSame(0, Booking::count());
    }

    public function test_the_past_is_closed_and_without_notice_the_running_slot_is_open(): void
    {
        $me = $this->makeUser();
        $this->fails(fn () => $this->bookings->create($me, $this->input(null, ['date' => '2026-12-14', 'start' => '08:00', 'end' => '08:30'])), __('rooms.errors.in_past'));
        // It is 09:00; the slot 09:00-09:30 is running now.
        $this->assertCount(1, $this->bookings->create($me, $this->input(null, ['date' => '2026-12-14', 'start' => '09:00', 'end' => '09:30'])));
    }

    public function test_a_manager_of_rooms_may_bypass_the_timing_rules_but_never_a_clash(): void
    {
        $admin = $this->makeUser(['admin']);
        $this->room()->update(['min_notice_minutes' => 600]);
        $this->assertCount(1, $this->bookings->create($admin, $this->input()));
        $this->fails(fn () => $this->bookings->create($admin, $this->input()), '15/12/2026');
    }

    public function test_bad_input_is_refused(): void
    {
        $me = $this->makeUser();
        foreach ([
            ['title' => '  '], ['title' => str_repeat('x', 161)], ['date' => '2026-02-31'], ['start' => '25:00'], ['end' => '10:00'], ['attendees' => 0], ['type_id' => 9999],
        ] as $bad) {
            $this->fails(fn () => $this->bookings->create($me, $this->input(null, $bad)));
        }
        $this->fails(fn () => $this->bookings->create($me, ['room_id' => 9999] + $this->input()), __('rooms.errors.room_unknown'));
        $this->assertSame(0, Booking::count());
    }

    public function test_the_lock_helper_runs_and_two_in_a_row_cannot_both_win(): void
    {
        $this->bookings->lock($this->room()->id);

        $a = $this->makeUser();
        $b = $this->makeUser();
        $this->bookings->create($a, $this->input());
        $this->fails(fn () => $this->bookings->create($b, $this->input()));
        $this->assertSame(1, Booking::count());
    }

    // ── Permissions ───────────────────────────────────────────────────────────────────

    public function test_people_without_the_permission_cannot_book(): void
    {
        $viewer = Role::create(['key' => 'viewer', 'name' => ['en' => 'Viewer']]);
        $viewer->setPermissions(['rooms.view']);
        $nobody = $this->makeUser([]);
        $nobody->assignRole($viewer);

        $this->expectException(AuthorizationException::class);
        $this->bookings->create($nobody, $this->input());
    }

    public function test_booking_for_someone_else_needs_the_permission(): void
    {
        $employee = $this->makeUser();
        $other = $this->makeUser();
        $manager = $this->makeUser([['manager', 'quality']]);

        $made = $this->bookings->create($manager, $this->input($this->room('boardroom'), ['user_id' => $other->id, 'start' => '10:00', 'end' => '11:00']));
        $this->assertSame($other->id, $made->first()->user_id);
        $this->assertSame($manager->id, $made->first()->created_by);

        $this->expectException(AuthorizationException::class);
        $this->bookings->create($employee, $this->input(null, ['user_id' => $other->id]));
    }

    public function test_owners_change_their_own_bookings_and_others_cannot_without_edit_any(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $b = $this->bookings->create($owner, $this->input())->first();

        $this->bookings->update($owner, $b, $this->input(null, ['title' => 'Renamed']));
        $this->assertSame('Renamed', $b->fresh()->title);
        $this->assertTrue($this->bookings->canEdit($owner, $b));
        $this->assertFalse($this->bookings->canEdit($other, $b));
        $this->assertFalse($this->bookings->canEdit(null, $b));

        $this->expectException(AuthorizationException::class);
        $this->bookings->update($other, $b, $this->input(null, ['title' => 'Hijacked']));
    }

    public function test_edit_any_may_change_and_cancel_anyones_booking(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeUser(['admin']);
        $b = $this->bookings->create($owner, $this->input())->first();

        $this->bookings->update($admin, $b, $this->input(null, ['title' => 'Moved by admin']));
        $this->assertSame(1, $this->bookings->cancel($admin, $b->fresh()));
        $this->assertTrue(AuditLog::where('action', 'booking.cancelled')->exists());
    }

    public function test_viewing_details_needs_rooms_view_or_being_the_person_it_is_for(): void
    {
        $owner = $this->makeUser();
        $b = $this->bookings->create($owner, $this->input())->first();
        $blind = Role::create(['key' => 'blind', 'name' => ['en' => 'No view']]);
        $blind->setPermissions(['rooms.book']);
        $stranger = $this->makeUser([]);
        $stranger->assignRole($blind);

        $this->assertTrue($this->bookings->canView($owner, $b));
        $this->assertTrue($this->bookings->canView($this->makeUser(), $b->fresh()), 'employees may see titles');
        $this->assertFalse($this->bookings->canView($stranger, $b));
        $this->assertFalse($this->bookings->canView(null, $b));
    }

    public function test_a_booking_that_has_ended_is_locked(): void
    {
        $owner = $this->makeUser();
        $b = $this->bookings->create($owner, $this->input())->first();
        $this->travelTo($b->ends_at->copy()->addHour());

        $this->fails(fn () => $this->bookings->cancel($owner, $b), __('rooms.errors.past_locked'));
        $this->fails(fn () => $this->bookings->update($owner, $b, $this->input()), __('rooms.errors.past_locked'));
    }

    // ── Approval ──────────────────────────────────────────────────────────────────────

    public function test_a_room_that_needs_approval_holds_the_slot_as_tentative(): void
    {
        $boardroom = $this->room('boardroom');
        $b = $this->bookings->create($this->makeUser(), $this->input($boardroom))->first();

        $this->assertSame(Booking::TENTATIVE, $b->status);
        $this->fails(fn () => $this->bookings->create($this->makeUser(), $this->input($boardroom)), '15/12/2026');
    }

    public function test_only_an_approver_of_that_room_can_decide(): void
    {
        $boardroom = $this->room('boardroom');
        $b = $this->bookings->create($this->makeUser(), $this->input($boardroom))->first();
        $qualityManager = $this->makeUser([['manager', 'quality']]);
        $logisticsManager = $this->makeUser([['manager', 'logistics']]);
        $employee = $this->makeUser();

        foreach ([$employee, $logisticsManager] as $nope) {
            try {
                $this->bookings->decide($nope, $b, true);
                $this->fail('should not be allowed');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->bookings->decide($qualityManager, $b, true, 'Fine');

        $b->refresh();
        $this->assertSame(Booking::CONFIRMED, $b->status);
        $this->assertSame($qualityManager->id, $b->decided_by);
        $this->assertSame('Fine', $b->decision_note);
        $this->assertTrue(AuditLog::where('action', 'booking.approved')->exists());
    }

    public function test_rejecting_frees_the_slot_and_a_decided_booking_cannot_be_decided_again(): void
    {
        $boardroom = $this->room('boardroom');
        $b = $this->bookings->create($this->makeUser(), $this->input($boardroom))->first();
        $admin = $this->makeUser(['admin']);

        $this->bookings->decide($admin, $b, false, 'No capacity');
        $this->assertSame(Booking::REJECTED, $b->fresh()->status);
        $this->bookings->create($this->makeUser(), $this->input($boardroom));
        $this->fails(fn () => $this->bookings->decide($admin, $b->fresh(), true), __('rooms.errors.not_pending'));
    }

    public function test_an_approver_booking_needs_no_approval_and_a_time_change_asks_again(): void
    {
        $boardroom = $this->room('boardroom');
        $approver = $this->makeUser([['manager', 'quality']]);
        $this->assertSame(Booking::CONFIRMED, $this->bookings->create($approver, $this->input($boardroom))->first()->status);

        $owner = $this->makeUser();
        $b = $this->bookings->create($owner, $this->input($boardroom, ['start' => '13:00', 'end' => '14:00']))->first();
        $this->bookings->decide($approver, $b, true);
        $this->bookings->update($owner, $b->fresh(), $this->input($boardroom, ['title' => 'Only the title', 'start' => '13:00', 'end' => '14:00']));
        $this->assertSame(Booking::CONFIRMED, $b->fresh()->status, 'title only: still approved');
        $this->bookings->update($owner, $b->fresh(), $this->input($boardroom, ['start' => '14:00', 'end' => '15:00']));
        $this->assertSame(Booking::TENTATIVE, $b->fresh()->status, 'new time: needs approval again');
    }

    // ── Repeating bookings ────────────────────────────────────────────────────────────

    private function weekly(array $over = []): array
    {
        return $this->input(null, ['repeat' => ['freq' => 'weekly', 'interval' => 1, 'weekdays' => [2], 'count' => 4]] + $over);
    }

    public function test_a_repeating_booking_creates_every_occurrence_and_a_series(): void
    {
        $made = $this->bookings->create($this->makeUser(), $this->weekly());

        $this->assertCount(4, $made);
        $this->assertSame(['2026-12-15', '2026-12-22', '2026-12-29', '2027-01-05'], $made->map(fn ($b) => $b->localStart()->format('Y-m-d'))->all());
        $this->assertSame(1, BookingSeries::count());
        $this->assertTrue(BookingSeries::first()->is_ended, 'a counted series has all its occurrences already');
        $this->assertTrue($made->every(fn ($b) => $b->series_id === BookingSeries::first()->id));
    }

    public function test_one_clash_in_a_series_creates_nothing(): void
    {
        $this->bookings->create($this->makeUser(), $this->input(null, ['date' => '2026-12-29', 'title' => 'In the way']));

        $e = $this->fails(fn () => $this->bookings->create($this->makeUser(), $this->weekly()), '29/12/2026');
        $this->assertSame(1, Booking::count());
        $this->assertSame(0, BookingSeries::count());
        $this->assertCount(1, $e->conflicts);
    }

    public function test_changing_this_occurrence_only_sets_it_apart_from_the_series(): void
    {
        $owner = $this->makeUser();
        $made = $this->bookings->create($owner, $this->weekly());

        $this->bookings->update($owner, $made[1], $this->input(null, ['date' => '2026-12-23', 'title' => 'Moved once']), 'this');

        $b = $made[1]->fresh();
        $this->assertSame('Moved once', $b->title);
        $this->assertSame('2026-12-23', $b->localStart()->format('Y-m-d'));
        $this->assertTrue($b->series_exception);
        $this->assertSame('Weekly sync', $made[2]->fresh()->title);
    }

    public function test_following_and_all_keep_each_day_and_change_the_rest(): void
    {
        $owner = $this->makeUser();
        $made = $this->bookings->create($owner, $this->weekly());

        $count = $this->bookings->update($owner, $made[1], $this->input(null, ['title' => 'From now on', 'start' => '14:00', 'end' => '15:30']), 'following')->count();

        $this->assertSame(3, $count);
        $this->assertSame('Weekly sync', $made[0]->fresh()->title);
        foreach ([1, 2, 3] as $i) {
            $b = $made[$i]->fresh();
            $this->assertSame('From now on', $b->title);
            $this->assertSame('14:00', $b->localStart()->format('H:i'));
            $this->assertSame('15:30', $b->localEnd()->format('H:i'));
        }
        $this->assertSame(['2026-12-22', '2026-12-29', '2027-01-05'], collect([1, 2, 3])->map(fn ($i) => $made[$i]->fresh()->localStart()->format('Y-m-d'))->all());

        // "All" means every occurrence still to come: once the first two are past they are left alone.
        $this->travelTo(Carbon::parse('2026-12-23 10:00:00', 'UTC'));
        $this->bookings->update($owner, $made[3]->fresh(), $this->input(null, ['title' => 'Everything coming up', 'start' => '14:00', 'end' => '15:30']), 'all');
        $this->assertSame('Weekly sync', $made[0]->fresh()->title);
        $this->assertSame('From now on', $made[1]->fresh()->title);
        $this->assertSame('Everything coming up', $made[2]->fresh()->title);
        $this->assertSame('Everything coming up', $made[3]->fresh()->title);
    }

    public function test_cancelling_this_following_or_all(): void
    {
        $owner = $this->makeUser();
        $made = $this->bookings->create($owner, $this->weekly());

        $this->assertSame(1, $this->bookings->cancel($owner, $made[0], 'this'));
        $this->assertSame(Booking::CANCELLED, $made[0]->fresh()->status);

        $this->assertSame(2, $this->bookings->cancel($owner, $made[2], 'following'));
        $this->assertSame([Booking::CANCELLED, Booking::CONFIRMED, Booking::CANCELLED, Booking::CANCELLED], $made->map(fn ($b) => $b->fresh()->status)->all());
        $this->assertTrue(BookingSeries::first()->is_ended);
    }

    public function test_the_nightly_command_extends_series_without_recreating_cancelled_days(): void
    {
        $owner = $this->makeUser();
        $made = $this->bookings->create($owner, $this->input(null, ['repeat' => ['freq' => 'weekly', 'interval' => 1, 'weekdays' => [2], 'until' => '2028-12-31']]));
        $first = $made->count();
        $this->assertGreaterThan(40, $first);
        $this->assertFalse(BookingSeries::first()->is_ended);

        $this->bookings->cancel($owner, $made[1], 'this');
        $this->travelTo(now()->addMonths(3));
        $this->artisan('rooms:extend-series')->assertSuccessful();

        $this->assertGreaterThan($first, Booking::count());
        $this->assertSame(Booking::CANCELLED, $made[1]->fresh()->status);
        $this->assertSame(1, Booking::where('series_id', BookingSeries::first()->id)->where('status', Booking::CANCELLED)->count());
    }

    public function test_invalid_repeat_rules_are_refused_without_creating_anything(): void
    {
        $me = $this->makeUser();
        $this->fails(fn () => $this->bookings->create($me, $this->input(null, ['repeat' => ['freq' => 'daily']])), __('rooms.errors.repeat_end'));
        $this->fails(fn () => $this->bookings->create($me, $this->input(null, ['repeat' => ['freq' => 'daily', 'until' => '2026-12-01']])), __('rooms.errors.repeat_until'));
        $this->assertSame(0, Booking::count());
    }
}
