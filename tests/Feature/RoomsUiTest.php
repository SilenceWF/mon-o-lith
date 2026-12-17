<?php

namespace Tests\Feature;

use App\Livewire\Rooms\BookingSheet;
use App\Livewire\Rooms\Calendar;
use App\Livewire\Rooms\Find;
use App\Livewire\Rooms\Manage;
use App\Livewire\Rooms\Mine;
use App\Mail\Rooms\BookingNotice;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Room;
use App\Models\RoomArea;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class RoomsUiTest extends TestCase
{
    use RefreshDatabase, RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
    }

    private function book(string $title = 'Planning', array $over = [], $who = null): Booking
    {
        return app(Bookings::class)->create($who ?? $this->makeUser(), $this->input(null, $over + ['title' => $title]))->first();
    }

    // ── Calendar views ────────────────────────────────────────────────────────────────

    public function test_day_week_and_month_show_the_booking_and_the_rooms(): void
    {
        $me = $this->makeUser();
        $this->book('Quarterly planning', ['date' => '2026-12-16'], $me);

        Livewire::actingAs($me)->withQueryParams(['date' => '2026-12-16', 'view' => 'day'])->test(Calendar::class)
            ->assertSee('Quarterly planning')->assertSee($this->room('room-0b')->label())->assertSee(__('rooms.calendar.view_day'))
            ->assertSee($this->type('internal')->label());
        Livewire::actingAs($me)->withQueryParams(['date' => '2026-12-16', 'view' => 'week', 'room' => $this->room()->id])->test(Calendar::class)
            ->assertSee('Quarterly planning')->assertSee('16/12')->assertOk();
        Livewire::actingAs($me)->withQueryParams(['date' => '2026-12-16', 'view' => 'month'])->test(Calendar::class)->assertSee('Quarterly planning');
    }

    public function test_the_header_shows_the_area_and_navigation_moves_in_time(): void
    {
        $me = $this->makeUser();
        $c = Livewire::actingAs($me)->withQueryParams(['date' => '2026-12-16'])->test(Calendar::class)->assertSee('HQ');

        $c->call('step', 1)->assertSet('date', '2026-12-17');
        $c->call('setView', 'week')->call('step', 1)->assertSet('date', '2026-12-24');
        $c->call('setView', 'month')->call('step', -1)->assertSet('date', '2026-11-24');
        $c->call('openDay', '2026-12-05')->assertSet('view', 'day')->assertSet('date', '2026-12-05');
        $c->call('today')->assertSet('date', '2026-12-14');
        $c->call('goto', 'garbage')->assertSet('date', '2026-12-14');
    }

    public function test_the_calendar_reads_a_fixed_number_of_queries_however_many_bookings_there_are(): void
    {
        $me = $this->makeUser();
        $count = function () use ($me): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            foreach (['day', 'week', 'month'] as $view) {
                Livewire::actingAs($me)->withQueryParams(['date' => '2026-12-15', 'view' => $view, 'room' => $this->room()->id])->test(Calendar::class);
            }
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->book('One', ['date' => '2026-12-15']);
        $count(); // warm-up: permissions and settings are read once per process
        $few = $count();
        foreach (['room-2a', 'room-0a', 'room-0b'] as $key) {
            foreach (range(7, 17) as $hour) {
                if ($key === 'room-2a' && $hour === 10) {
                    continue; // taken by "One"
                }
                $this->book("Meeting $key $hour", ['room_id' => $this->room($key)->id, 'date' => '2026-12-15', 'start' => sprintf('%02d:00', $hour), 'end' => sprintf('%02d:30', $hour)], $this->makeUser());
            }
        }
        $this->assertGreaterThan(25, Booking::count());

        $this->assertSame($few, $count(), 'the number of queries must not grow with the number of bookings');
        $this->assertLessThan(30, $few, 'a handful of queries for day, week and month together');
    }

    // ── The sheet ─────────────────────────────────────────────────────────────────────

    public function test_clicking_a_slot_prefills_the_form_and_saving_books_the_room(): void
    {
        $me = $this->makeUser();
        $room = $this->room();

        Livewire::actingAs($me)->test(BookingSheet::class)
            ->dispatch('booking-new', room: $room->id, start: '2026-12-15T10:00', end: '2026-12-15T11:30')
            ->assertSet('open', true)->assertSet('mode', 'form')->assertSet('roomId', $room->id)->assertSet('date', '2026-12-15')->assertSet('start', '10:00')->assertSet('end', '11:30')
            ->set('title', 'From the sheet')->call('save')
            ->assertSet('open', false)->assertDispatched('booking-saved')->assertDispatched('toast');

        $b = Booking::firstWhere('title', 'From the sheet');
        $this->assertSame($me->id, $b->user_id);
        $this->assertSame('09:30', $b->ends_at->format('H:i'), '11:30 Athens in winter is 09:30 UTC');
    }

    public function test_a_dragged_range_uses_its_end_and_a_single_click_one_slot(): void
    {
        $me = $this->makeUser();
        $sheet = Livewire::actingAs($me)->test(BookingSheet::class);

        $sheet->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T10:00', end: '2026-12-15T10:30')->assertSet('end', '10:30');
        $sheet->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T10:00')->assertSet('end', '10:30');
        $sheet->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T10:00', end: '2026-12-15T09:00')->assertSet('end', '10:30', 'an end before the start is ignored');
    }

    public function test_the_form_keeps_times_inside_the_rooms_hours_when_the_room_changes(): void
    {
        $me = $this->makeUser();

        Livewire::actingAs($me)->test(BookingSheet::class)
            ->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T07:30', end: '2026-12-15T08:00')
            ->set('roomId', $this->room('boardroom')->id)->assertSet('start', '08:00')->assertSet('end', '08:30');
    }

    public function test_a_clash_is_explained_without_naming_the_other_booking(): void
    {
        $this->book('Someone elses secret', ['start' => '10:00', 'end' => '11:00']);

        $sheet = Livewire::actingAs($this->makeUser())->test(BookingSheet::class)
            ->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T10:30', end: '2026-12-15T11:30')
            ->set('title', 'Mine')->call('save')->assertSet('open', true)->assertDontSee('Someone elses secret');
        $this->assertStringContainsString('15/12/2026', $sheet->get('problems')[0]);
        $this->assertSame(1, Booking::count());
    }

    public function test_a_repeating_booking_can_be_made_from_the_form(): void
    {
        $me = $this->makeUser();

        Livewire::actingAs($me)->test(BookingSheet::class)
            ->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T10:00')
            ->set('title', 'Standup')->set('freq', 'weekly')->set('weekdays', [2])->set('repeatEnd', 'count')->set('count', 3)->call('save')->assertSet('open', false);

        $this->assertSame(['2026-12-15', '2026-12-22', '2026-12-29'], Booking::orderBy('starts_at')->get()->map(fn ($b) => $b->localStart()->format('Y-m-d'))->all());
        $this->assertSame(1, Booking::distinct('series_id')->count('series_id'));
    }

    public function test_editing_one_occurrence_apart_and_cancelling_the_following_ones(): void
    {
        $me = $this->makeUser();
        $made = app(Bookings::class)->create($me, $this->input(null, ['repeat' => ['freq' => 'weekly', 'weekdays' => [2], 'count' => 4]]));

        Livewire::actingAs($me)->test(BookingSheet::class)->dispatch('booking-open', id: $made[1]->id)->call('edit')
            ->assertSet('title', 'Weekly sync')->set('title', 'Changed once')->set('scope', 'this')->call('save')->assertSet('open', false);
        $this->assertSame('Changed once', $made[1]->fresh()->title);
        $this->assertSame('Weekly sync', $made[2]->fresh()->title);

        Livewire::actingAs($me)->test(BookingSheet::class)->dispatch('booking-open', id: $made[2]->id)->call('askCancel')
            ->assertSet('mode', 'cancel')->set('scope', 'following')->call('confirmCancel')->assertSet('open', false)->assertDispatched('booking-saved');
        $this->assertSame([Booking::CONFIRMED, Booking::CONFIRMED, Booking::CANCELLED, Booking::CANCELLED], $made->map(fn ($b) => $b->fresh()->status)->all());
    }

    public function test_copy_starts_a_new_booking_from_an_old_one(): void
    {
        $me = $this->makeUser();
        $b = $this->book('Original', [], $me);

        Livewire::actingAs($me)->test(BookingSheet::class)->dispatch('booking-open', id: $b->id)->call('copy')
            ->assertSet('mode', 'form')->assertSet('bookingId', null)->assertSet('title', 'Original')->assertSet('start', '10:00');
    }

    public function test_a_room_that_needs_approval_says_so_and_the_request_is_tentative(): void
    {
        $board = $this->room('boardroom');
        $sheet = Livewire::actingAs($this->makeUser())->test(BookingSheet::class)
            ->dispatch('booking-new', room: $board->id, start: '2026-12-15T10:00')->assertSee(__('rooms.sheet.needs_approval'))
            ->set('title', 'Ask nicely')->call('save')->assertSet('open', false);

        $this->assertSame(Booking::TENTATIVE, Booking::firstWhere('title', 'Ask nicely')->status);
    }

    public function test_only_people_who_may_book_for_others_get_the_who_for_choice(): void
    {
        $board = $this->room('boardroom');
        Livewire::actingAs($this->makeUser([['manager', 'quality']]))->test(BookingSheet::class)
            ->dispatch('booking-new', room: $board->id, start: '2026-12-15T10:00')->assertSee(__('rooms.sheet.book_for'));
        Livewire::actingAs($this->makeUser())->test(BookingSheet::class)
            ->dispatch('booking-new', room: $this->room()->id, start: '2026-12-15T10:00')->assertDontSee(__('rooms.sheet.book_for'));
    }

    // ── Find a room, my bookings ──────────────────────────────────────────────────────

    public function test_find_a_room_lists_only_what_is_free_and_fits(): void
    {
        $this->book('Taking 2A', ['start' => '10:00', 'end' => '11:00']);
        $find = fn () => Livewire::actingAs($this->makeUser())->test(Find::class)->set('date', '2026-12-15')->set('start', '10:00')->set('end', '11:00');

        $find()->assertDontSee($this->room('room-2a')->label())->assertSee($this->room('room-0a')->label())->assertSee($this->room('room-0b')->label());
        $find()->set('capacity', 11)->assertSee($this->room('boardroom')->label())->assertDontSee($this->room('room-0b')->label());
        $find()->set('equipment', ['projector'])->assertSee($this->room('room-0b')->label())->assertDontSee($this->room('room-0a')->label());
        $find()->set('start', '12:00')->set('end', '11:00')->assertSee(__('rooms.find.invalid'));
    }

    public function test_my_bookings_shows_mine_upcoming_and_past_and_nobody_elses(): void
    {
        $me = $this->makeUser();
        $this->book('My coming one', ['date' => '2026-12-16'], $me);
        $past = $this->book('My old one', ['date' => '2026-12-15', 'start' => '14:00', 'end' => '15:00'], $me);
        $this->book('Not mine', ['start' => '12:00', 'end' => '13:00'], $this->makeUser());
        $this->travelTo($past->ends_at->copy()->addHour());

        Livewire::actingAs($me)->test(Mine::class)->assertSee('My coming one')->assertDontSee('My old one')->assertDontSee('Not mine')
            ->call('setTab', 'past')->assertSee('My old one')->assertDontSee('Not mine');
    }

    // ── Room administration ───────────────────────────────────────────────────────────

    public function test_an_administrator_adds_an_area_a_type_and_a_room(): void
    {
        $admin = $this->makeUser(['admin']);
        $c = Livewire::actingAs($admin)->test(Manage::class);

        $c->call('newArea')->set('f.name_en', 'Annex')->set('f.name_el', 'Παράρτημα')->call('saveArea')->assertSet('editing', null);
        $c->call('newType')->set('f.name_en', 'Training')->set('f.color', '#ff00aa')->call('saveType')->assertSet('editing', null);
        $area = RoomArea::firstWhere('key', 'annex');
        $c->call('newRoom')->set('f.name_en', 'Lab')->set('f.area_id', $area->id)->set('f.capacity', 6)->set('f.equipment', 'screen, phone')
            ->set('f.open_time', '09:00')->set('f.close_time', '17:00')->set('f.slot_minutes', 15)->set('f.requires_approval', true)->set('f.blocked', [(string) BookingType::firstWhere('key', 'training')->id])->call('saveRoom')->assertSet('editing', null);

        $room = Room::firstWhere('key', 'lab');
        $this->assertSame(['screen', 'phone'], $room->equipment);
        $this->assertTrue($room->requires_approval);
        $this->assertSame(15, $room->slot_minutes);
        $this->assertSame(['training'], $room->blockedTypes->pluck('key')->all());
        $this->assertSame(32, strlen($room->display_secret));
        foreach (['room_area.created', 'booking_type.created', 'room.created'] as $action) {
            $this->assertTrue(AuditLog::where('action', $action)->exists(), $action);
        }
    }

    public function test_the_room_form_validates(): void
    {
        $c = Livewire::actingAs($this->makeUser(['admin']))->test(Manage::class)->call('newRoom');

        $c->set('f.open_time', '18:00')->set('f.close_time', '08:00')->call('saveRoom')->assertHasErrors(['f.close_time']);
        $c->set('f.open_time', '08:00')->set('f.close_time', '18:00')->set('f.capacity', 0)->call('saveRoom')->assertHasErrors(['f.capacity']);
        $c->set('f.capacity', 4)->set('f.name_en', '')->set('f.name_el', '')->call('saveRoom')->assertHasErrors(['f.name_en']);
        $c->set('f.name_en', 'X')->set('f.admin_email', 'nope')->call('saveRoom')->assertHasErrors(['f.admin_email']);
    }

    public function test_rooms_with_bookings_and_types_in_use_cannot_be_deleted(): void
    {
        $this->book();
        $c = Livewire::actingAs($this->makeUser(['admin']))->test(Manage::class);

        $c->call('deleteRoom', $this->room()->id)->assertSet('error', __('rooms.manage.room_has_bookings'));
        $c->call('deleteType', $this->type()->id)->assertSet('error', __('rooms.manage.type_in_use'));
        $c->call('deleteArea', RoomArea::first()->id)->assertSet('error', __('rooms.manage.area_has_rooms'));
        $this->assertTrue(Room::whereKey($this->room()->id)->exists());

        $c->call('deleteRoom', $this->room('room-0a')->id);
        $this->assertFalse(Room::where('key', 'room-0a')->exists());
        $this->assertTrue(AuditLog::where('action', 'room.deleted')->exists());
    }

    public function test_regenerating_the_wall_display_link_is_audited_and_changes_the_secret(): void
    {
        $room = $this->room();
        $old = $room->display_secret;

        Livewire::actingAs($this->makeUser(['admin']))->test(Manage::class)->call('regenerateLink', $room->id)->assertDispatched('toast');

        $this->assertNotSame($old, $room->fresh()->display_secret);
        $this->assertTrue(AuditLog::where('action', 'room.display_link_regenerated')->exists());
    }

    public function test_editing_a_room_changes_its_rules_for_the_next_booking(): void
    {
        $room = $this->room();
        Livewire::actingAs($this->makeUser(['admin']))->test(Manage::class)->call('editRoom', $room->id)
            ->assertSet('f.capacity', 12)->set('f.max_duration_minutes', 60)->call('saveRoom');

        $this->expectException(BookingException::class);
        app(Bookings::class)->create($this->makeUser(), $this->input($room->fresh(), ['start' => '10:00', 'end' => '12:00']));
    }

    // ── Mail ──────────────────────────────────────────────────────────────────────────

    private function mailOn(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hub@example.test']);
        app(Settings::class)->set('mail', ['sending_enabled' => true]);
        Mail::fake();
    }

    public function test_no_mail_is_sent_until_an_administrator_has_turned_sending_on(): void
    {
        Mail::fake();
        $this->book();

        Mail::assertNothingSent();
    }

    public function test_the_owner_gets_a_confirmation_with_a_calendar_file(): void
    {
        $this->mailOn();
        $me = $this->makeUser(['employee'], ['email' => 'olga@example.test']);
        $this->book('Mail test', [], $me);

        Mail::assertSent(BookingNotice::class, function (BookingNotice $m) {
            $this->assertSame('confirmed', $m->kind);
            $this->assertCount(1, $m->attachments());
            $html = $m->render();
            $this->assertStringContainsString('Mail test', $html);
            $this->assertStringContainsString(loc($this->room()->name, 'el'), $html, 'written in the person\'s language (the company default is Greek)');

            return $m->hasTo('olga@example.test');
        });
    }

    public function test_requests_ask_the_contact_and_decisions_tell_the_requester(): void
    {
        $this->mailOn();
        $owner = $this->makeUser(['employee'], ['email' => 'req@example.test']);
        $b = app(Bookings::class)->create($owner, $this->input($this->room('boardroom')))->first();

        Mail::assertSent(BookingNotice::class, fn ($m) => $m->kind === 'pending' && $m->hasTo('req@example.test'));
        Mail::assertSent(BookingNotice::class, fn ($m) => $m->kind === 'approval' && $m->hasTo('boardroom@helios-foods.example'));

        app(Bookings::class)->decide($this->makeUser(['admin']), $b->fresh(), true, 'Go ahead');
        Mail::assertSent(BookingNotice::class, fn ($m) => $m->kind === 'approved' && $m->hasTo('req@example.test') && $m->note === 'Go ahead');
    }

    public function test_cancelling_tells_the_owner_unless_they_did_it_themselves(): void
    {
        $this->mailOn();
        $owner = $this->makeUser(['employee'], ['email' => 'own@example.test']);
        $b = $this->book('To cancel', [], $owner);
        app(Bookings::class)->cancel($owner, $b);
        Mail::assertNotSent(BookingNotice::class, fn ($m) => $m->kind === 'cancelled');

        $b2 = $this->book('To cancel too', ['start' => '12:00', 'end' => '13:00'], $owner);
        app(Bookings::class)->cancel($this->makeUser(['admin']), $b2);
        Mail::assertSent(BookingNotice::class, fn ($m) => $m->kind === 'cancelled' && $m->hasTo('own@example.test'));
    }

    public function test_a_mail_failure_never_stops_a_booking(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hub@example.test']);
        app(Settings::class)->set('mail', ['sending_enabled' => true]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP is down'));

        $made = app(Bookings::class)->create($this->makeUser(['employee'], ['email' => 'a@example.test']), $this->input());

        $this->assertCount(1, $made);
        $this->assertSame(1, Booking::count());
    }

    public function test_mail_is_written_in_the_language_of_the_person(): void
    {
        $this->mailOn();
        $greek = $this->makeUser(['employee'], ['email' => 'el@example.test', 'locale' => 'el']);
        $this->book('Ελληνικά', [], $greek);

        Mail::assertSent(BookingNotice::class, function (BookingNotice $m) {
            $this->assertStringContainsString('Η αίθουσά σας έχει κλειστεί', $m->render());
            $this->assertStringContainsString('Η αίθουσα είναι δική σας', $m->render());

            return true;
        });
    }

    // ── Language ──────────────────────────────────────────────────────────────────────

    private function flatten(array $a, string $prefix = ''): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            is_array($v) ? $out += $this->flatten($v, $prefix.$k.'.') : $out[$prefix.$k] = $v;
        }

        return $out;
    }

    public function test_english_and_greek_have_exactly_the_same_keys_and_no_empty_text(): void
    {
        $en = $this->flatten(require lang_path('en/rooms.php'));
        $el = $this->flatten(require lang_path('el/rooms.php'));

        $this->assertSame([], array_diff(array_keys($en), array_keys($el)), 'missing in Greek');
        $this->assertSame([], array_diff(array_keys($el), array_keys($en)), 'missing in English');
        foreach ([$en, $el] as $table) {
            foreach ($table as $key => $text) {
                $this->assertNotSame('', trim((string) $text), $key);
            }
        }
        foreach ($en as $key => $text) {
            preg_match_all('/:[a-z_]+/', (string) $text, $a);
            preg_match_all('/:[a-z_]+/', (string) $el[$key], $b);
            $this->assertEqualsCanonicalizing($a[0], $b[0], "placeholders differ in $key");
        }
    }

    public function test_every_literal_rooms_key_used_in_the_code_exists(): void
    {
        $keys = $this->flatten(require lang_path('en/rooms.php'));
        $files = array_merge(
            glob(app_path('Livewire/Rooms/*.php')), glob(app_path('Services/Rooms/*.php')), glob(app_path('Modules/Rooms/*.php')), glob(app_path('Mail/Rooms/*.php')),
            glob(app_path('Exports/Rooms*.php')), glob(resource_path('views/livewire/rooms/*.blade.php')), glob(resource_path('views/livewire/rooms/partials/*.blade.php')), glob(resource_path('views/emails/rooms/*.blade.php')),
        );
        $missing = [];
        foreach ($files as $file) {
            preg_match_all("/(?:__|trans_choice)\\('rooms\\.([a-z_.\\-]*[a-z0-9])'/", file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                if (! isset($keys[$key])) {
                    $missing[] = basename($file).': rooms.'.$key;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }
}
