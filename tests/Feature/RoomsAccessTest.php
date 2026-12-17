<?php

namespace Tests\Feature;

use App\Exports\RoomsBookingsExport;
use App\Livewire\Rooms\Approvals;
use App\Livewire\Rooms\BookingSheet;
use App\Livewire\Rooms\Calendar;
use App\Livewire\Rooms\Display;
use App\Livewire\Rooms\Manage;
use App\Livewire\Rooms\NowWidget;
use App\Models\Booking;
use App\Models\Role;
use App\Services\Rooms\Bookings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class RoomsAccessTest extends TestCase
{
    use RefreshDatabase, RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
    }

    /** Requests after this one are made by a visitor again (actingAs otherwise sticks for the rest of the test). */
    private function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function book(?string $title = 'Secret layoffs plan', array $over = [], $who = null): Booking
    {
        return app(Bookings::class)->create($who ?? $this->makeUser(['employee'], ['name' => 'Olga Hiddenperson']), $this->input(null, $over + ['title' => $title, 'description' => 'Hidden description']))->first();
    }

    // ── Visitors ──────────────────────────────────────────────────────────────────────

    public function test_visitors_get_a_board_that_says_only_free_or_busy(): void
    {
        // Running right now (09:00 Athens), so the room is busy.
        $this->book(over: ['date' => '2026-12-14', 'start' => '09:00', 'end' => '10:00']);

        $this->get('/rooms')->assertOk()
            ->assertSee($this->room()->label())
            ->assertSee(__('rooms.board.busy'))
            ->assertSee(__('rooms.board.sign_in'))
            ->assertDontSee('Secret layoffs plan')->assertDontSee('Hidden description')->assertDontSee('Olga Hiddenperson');
    }

    public function test_signed_in_people_without_rooms_view_get_the_board_too(): void
    {
        $this->book();
        $role = Role::create(['key' => 'booker', 'name' => ['en' => 'Booker']]);
        $role->setPermissions(['rooms.book']);
        $person = $this->makeUser([]);
        $person->assignRole($role);

        $this->actingAs($person)->get('/rooms?date=2026-12-15')->assertOk()->assertDontSee('Secret layoffs plan')->assertSee(__('rooms.board.lead_limited'));
    }

    public function test_employees_see_titles_in_the_calendar(): void
    {
        $this->book();

        $this->actingAs($this->makeUser())->get('/rooms?date=2026-12-15')->assertOk()->assertSee('Secret layoffs plan');
    }

    public function test_the_rooms_entry_and_tile_are_open_to_visitors_and_the_widget_is_guest_safe(): void
    {
        $this->book(over: ['date' => '2026-12-14', 'start' => '09:00', 'end' => '10:00']);

        $this->get('/')->assertOk()->assertSee(route('rooms.index'))->assertSee(__('rooms.widget.title'))->assertDontSee('Secret layoffs plan');
        Livewire::test(NowWidget::class)->assertSee($this->room()->label())->assertSee(__('rooms.board.busy'))->assertDontSee('Secret layoffs plan');
    }

    public function test_the_widget_lists_my_own_bookings_today_for_signed_in_people(): void
    {
        $me = $this->makeUser();
        $this->book('My lunch talk', ['date' => '2026-12-14', 'start' => '13:00', 'end' => '14:00'], $me);
        $this->book('Someone elses', ['date' => '2026-12-14', 'start' => '15:00', 'end' => '16:00', 'type_id' => $this->type()->id]);

        Livewire::actingAs($me)->test(NowWidget::class)->assertSee('My lunch talk')->assertDontSee('Someone elses');
    }

    public function test_the_other_pages_need_an_account_and_the_right_permission(): void
    {
        foreach (['/rooms/find', '/rooms/mine', '/rooms/approvals', '/rooms/manage'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
        $employee = $this->makeUser();
        $this->actingAs($employee)->get('/rooms/find')->assertOk();
        $this->actingAs($employee)->get('/rooms/mine')->assertOk();
        $this->actingAs($employee)->get('/rooms/approvals')->assertForbidden();
        $this->actingAs($employee)->get('/rooms/manage')->assertForbidden();
        $this->actingAs($this->makeUser([['manager', 'quality']]))->get('/rooms/approvals')->assertOk();
        $this->actingAs($this->makeUser(['admin']))->get('/rooms/manage')->assertOk();
    }

    // ── Direct calls to Livewire actions (what the buttons do, without the buttons) ────

    public function test_a_visitor_who_tries_to_book_is_sent_to_sign_in(): void
    {
        Livewire::test(BookingSheet::class)
            ->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T10:00')
            ->assertDispatched('hub:signin')->assertSet('open', false);
        Livewire::test(BookingSheet::class)->call('save')->assertDispatched('hub:signin');
    }

    public function test_someone_who_may_not_book_cannot_open_the_form(): void
    {
        $role = Role::create(['key' => 'reader', 'name' => ['en' => 'Reader']]);
        $role->setPermissions(['rooms.view']);
        $reader = $this->makeUser([]);
        $reader->assignRole($role);

        Livewire::actingAs($reader)->test(BookingSheet::class)
            ->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T10:00')->assertSet('open', false);
    }

    public function test_the_sheet_will_not_open_a_booking_the_person_may_not_see(): void
    {
        $booking = $this->book();
        $role = Role::create(['key' => 'blind', 'name' => ['en' => 'Blind']]);
        $role->setPermissions(['rooms.book']);
        $blind = $this->makeUser([]);
        $blind->assignRole($role);

        Livewire::actingAs($blind)->test(BookingSheet::class)->dispatch('booking-open', id: $booking->id)->assertSet('open', false)->assertDontSee('Secret layoffs plan');
        $this->asGuest();
        Livewire::test(BookingSheet::class)->dispatch('booking-open', id: $booking->id)->assertSet('open', false)->assertDispatched('hub:signin');
    }

    public function test_changing_or_cancelling_someone_elses_booking_through_the_sheet_is_refused(): void
    {
        $booking = $this->book();
        $other = $this->makeUser();

        // A fresh component for each call: after an error response the test harness has no state to continue from.
        $open = fn () => Livewire::actingAs($other)->test(BookingSheet::class)->dispatch('booking-open', id: $booking->id)->assertSet('open', true);
        $open()->call('edit')->assertForbidden();
        $open()->call('askCancel')->assertForbidden();
        $open()->call('confirmCancel')->assertSet('problems', [__('rooms.errors.not_allowed')]);
        $this->assertSame(Booking::CONFIRMED, $booking->fresh()->status);
    }

    public function test_deciding_through_the_sheet_needs_the_approve_permission(): void
    {
        $boardroom = $this->room('boardroom');
        $booking = app(Bookings::class)->create($this->makeUser(), $this->input($boardroom))->first();

        $employee = $this->makeUser();
        Livewire::actingAs($employee)->test(BookingSheet::class)->dispatch('booking-open', id: $booking->id)->call('askDecide')->assertForbidden();
        Livewire::actingAs($employee)->test(BookingSheet::class)->dispatch('booking-open', id: $booking->id)->call('approve')->assertSet('problems', [__('rooms.errors.not_allowed')]);
        $this->assertSame(Booking::TENTATIVE, $booking->fresh()->status);

        // A manager of another department cannot even open it, let alone decide.
        Livewire::actingAs($this->makeUser([['manager', 'logistics']]))->test(BookingSheet::class)->dispatch('booking-open', id: $booking->id)->assertSet('open', false);
        $this->assertSame(Booking::TENTATIVE, $booking->fresh()->status);

        Livewire::actingAs($this->makeUser([['manager', 'quality']]))->test(BookingSheet::class)->dispatch('booking-open', id: $booking->id)->call('approve')->assertDispatched('booking-saved');
        $this->assertSame(Booking::CONFIRMED, $booking->fresh()->status);
    }

    public function test_the_booking_id_cannot_be_changed_from_the_browser(): void
    {
        $booking = $this->book();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($this->makeUser())->test(BookingSheet::class)->set('bookingId', $booking->id);
    }

    /** A weekly series in the Boardroom (Quality decides), of which the second occurrence now sits in a Logistics-owned room. */
    private function seriesWithOneMovedAway(): array
    {
        $board = $this->room('boardroom');
        $other = $this->room('room-2a');
        $other->update(['department_id' => $this->department('logistics')->id, 'requires_approval' => true]);

        $series = app(Bookings::class)->create($this->makeUser(), $this->input($board, ['repeat' => ['freq' => 'weekly', 'count' => 3]]))->values();
        $series[1]->forceFill(['room_id' => $other->id])->save();

        return [$series, $other];
    }

    public function test_deciding_on_a_whole_series_skips_occurrences_in_rooms_outside_the_approvers_scope(): void
    {
        [$series] = $this->seriesWithOneMovedAway();
        $quality = $this->makeUser([['manager', 'quality']]);

        $this->assertSame(2, app(Bookings::class)->decide($quality, $series[0], true, null, 'all'));

        $this->assertSame(Booking::CONFIRMED, $series[0]->fresh()->status);
        $this->assertSame(Booking::TENTATIVE, $series[1]->fresh()->status, 'the occurrence in the Logistics room is not Quality\'s to decide');
        $this->assertSame(Booking::CONFIRMED, $series[2]->fresh()->status);

        // Logistics decides its own occurrence, but cannot reach the others through the series.
        $logistics = $this->makeUser([['manager', 'logistics']]);
        $this->assertSame(1, app(Bookings::class)->decide($logistics, $series[1], false, 'No', 'all'));
        $this->assertSame(Booking::REJECTED, $series[1]->fresh()->status);
        $this->assertSame(Booking::CONFIRMED, $series[0]->fresh()->status);
    }

    public function test_changing_or_cancelling_a_series_leaves_occurrences_the_person_may_not_edit(): void
    {
        [$series] = $this->seriesWithOneMovedAway();
        $owner = $series[0]->owner;
        $moved = $series[1];
        // The owner may book the Boardroom but not edit bookings made by others in the moved-away room.
        $owner->roles()->detach();
        $owner->assignRole(Role::where('key', 'employee')->firstOrFail());
        $moved->forceFill(['user_id' => $this->makeUser()->id, 'created_by' => null])->save();

        $this->assertSame(2, app(Bookings::class)->cancel($owner, $series[0]->fresh(), 'all'));
        $this->assertSame(Booking::CANCELLED, $series[0]->fresh()->status);
        $this->assertNotSame(Booking::CANCELLED, $moved->fresh()->status);
        $this->assertSame(Booking::CANCELLED, $series[2]->fresh()->status);
    }

    public function test_the_approvals_page_lists_only_what_the_person_may_decide(): void
    {
        $this->room('boardroom');
        app(Bookings::class)->create($this->makeUser(), $this->input($this->room('boardroom'), ['title' => 'Needs a decision']));

        Livewire::actingAs($this->makeUser([['manager', 'quality']]))->test(Approvals::class)->assertSee('Needs a decision');
        Livewire::actingAs($this->makeUser([['manager', 'logistics']]))->test(Approvals::class)->assertDontSee('Needs a decision');
        Livewire::actingAs($this->makeUser())->test(Approvals::class)->assertForbidden();
    }

    public function test_room_administration_checks_the_permission_on_every_action(): void
    {
        $employee = $this->makeUser();
        Livewire::actingAs($employee)->test(Manage::class)->assertForbidden();

        $admin = $this->makeUser(['admin']);
        $component = Livewire::actingAs($admin)->test(Manage::class);
        // The same component state, but now another person's session: every action refuses.
        $this->actingAs($employee);
        $component->call('newRoom')->assertForbidden();
    }

    // ── Query-string tampering ────────────────────────────────────────────────────────

    public function test_nonsense_in_the_address_bar_falls_back_to_today_and_the_day_view(): void
    {
        $this->actingAs($this->makeUser());

        Livewire::withQueryParams(['date' => 'not-a-date', 'view' => '<script>', 'area' => 9999, 'room' => 9999])->test(Calendar::class)
            ->assertSet('date', Carbon::now('Europe/Athens')->format('Y-m-d'))->assertSet('view', 'day')->assertOk();
    }

    // ── The wall display ──────────────────────────────────────────────────────────────

    public function test_a_valid_link_shows_the_room_without_signing_in(): void
    {
        $room = $this->room('room-2a');
        $this->book(over: ['date' => '2026-12-14', 'start' => '09:00', 'end' => '10:00']);

        $this->get($room->displayUrl())->assertOk()->assertSee($room->label())->assertSee(__('rooms.board.busy'))->assertDontSee('Secret layoffs plan')->assertDontSee('Olga Hiddenperson');
    }

    public function test_titles_appear_on_the_display_only_for_rooms_that_allow_it(): void
    {
        $board = $this->room('boardroom');
        $approver = $this->makeUser([['manager', 'quality']]);
        app(Bookings::class)->create($approver, $this->input($board, ['title' => 'Board agenda', 'date' => '2026-12-14', 'start' => '10:00', 'end' => '11:00']));
        $this->travelTo(Carbon::parse('2026-12-14 08:30:00', 'UTC'));

        $this->get($board->displayUrl())->assertOk()->assertSee('Board agenda');
        $board->update(['display_titles' => false]);
        $this->get($board->displayUrl())->assertOk()->assertDontSee('Board agenda');
    }

    public function test_tampered_or_missing_signatures_and_secrets_are_refused(): void
    {
        $room = $this->room();
        $url = $room->displayUrl();

        $this->get(preg_replace('/signature=[a-f0-9]+/', 'signature=deadbeef', $url))->assertForbidden();
        $this->get(route('rooms.display', ['room' => $room->id]))->assertForbidden();
        $this->get(route('rooms.display', ['room' => $room->id, 'k' => 'guess']))->assertForbidden();
        $this->get(str_replace('/display/'.$room->id, '/display/'.$this->room('room-0a')->id, $url))->assertForbidden();
    }

    public function test_a_new_secret_ends_the_links_that_were_handed_out(): void
    {
        $room = $this->room();
        $old = $room->displayUrl();
        $this->get($old)->assertOk();

        $room->regenerateDisplaySecret();

        $this->get($old)->assertForbidden();
        $this->get($room->fresh()->displayUrl())->assertOk();
    }

    public function test_an_open_display_notices_when_the_secret_changes_while_it_is_running(): void
    {
        $room = $this->room();
        $component = Livewire::withQueryParams(['k' => $room->display_secret])->test(Display::class, ['room' => $room])->assertSee($room->label());

        $room->regenerateDisplaySecret();

        $component->call('$refresh')->assertSee(__('rooms.display.invalid'))->assertDontSee($room->label());
    }

    public function test_an_inactive_room_has_no_display(): void
    {
        $room = $this->room();
        $url = $room->displayUrl();
        $room->update(['is_active' => false]);

        $this->get($url)->assertForbidden();
    }

    // ── Calendar file and Excel ───────────────────────────────────────────────────────

    public function test_the_booking_ics_is_for_people_who_may_see_the_booking(): void
    {
        $owner = $this->makeUser();
        $booking = $this->book('Budget, review; part 2', ['description' => "Line one\nLine two"], $owner);

        $response = $this->actingAs($owner)->get(route('rooms.ics', $booking))->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8');
        $ics = $response->getContent();
        $this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('DTSTART:20261215T080000Z', $ics);
        $this->assertStringContainsString('DTEND:20261215T090000Z', $ics);
        $this->assertStringContainsString('SUMMARY:Budget\, review\; part 2', $ics);
        $this->assertStringContainsString('LOCATION:'.$this->room()->label(), $ics);
        $this->assertStringContainsString('Line one\nLine two', $ics);
        $this->assertStringContainsString('STATUS:CONFIRMED', $ics);
        $this->assertStringContainsString("END:VCALENDAR\r\n", $ics);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), 'lines are folded at 75 bytes');
        }

        $this->asGuest()->get(route('rooms.ics', $booking))->assertRedirect(route('login'));
        $role = Role::create(['key' => 'blind', 'name' => ['en' => 'Blind']]);
        $role->setPermissions(['rooms.book']);
        $blind = $this->makeUser([]);
        $blind->assignRole($role);
        $this->actingAs($blind)->get(route('rooms.ics', $booking))->assertForbidden();
        app(Bookings::class)->cancel($owner, $booking);
        $this->actingAs($owner)->get(route('rooms.ics', $booking))->assertNotFound();
    }

    public function test_long_non_ascii_titles_fold_without_breaking_characters(): void
    {
        $owner = $this->makeUser();
        $booking = $this->book(str_repeat('Σύσκεψη ', 15), [], $owner);

        $ics = $this->actingAs($owner)->get(route('rooms.ics', $booking))->getContent();

        foreach (explode("\r\n", $ics) as $line) {
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
            $this->assertLessThanOrEqual(75, strlen($line));
        }
        $this->assertStringContainsString(str_repeat('Σύσκεψη ', 3), str_replace("\r\n ", '', $ics));
    }

    public function test_the_excel_export_needs_the_permission_and_a_sane_range(): void
    {
        $this->book();
        $auditor = $this->makeUser(['auditor']);
        $query = ['from' => '2026-12-01', 'to' => '2026-12-31'];

        $this->actingAs($this->makeUser())->get(route('rooms.export', $query))->assertForbidden();
        $this->asGuest()->get(route('rooms.export', $query))->assertRedirect(route('login'));
        $response = $this->actingAs($auditor)->get(route('rooms.export', $query))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));
        $this->actingAs($auditor)->get(route('rooms.export', ['from' => '2026-12-31', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
        $this->actingAs($auditor)->get(route('rooms.export', ['from' => '2020-01-01', 'to' => '2026-12-31']))->assertStatus(422);

        [$headers, $rows] = app(RoomsBookingsExport::class)->table('2026-12-01', '2026-12-31');
        $this->assertCount(14, $headers);
        $this->assertCount(1, $rows);
        $this->assertSame('Secret layoffs plan', $rows[0][6]);
    }
}
