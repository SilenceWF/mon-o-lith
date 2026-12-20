<?php

namespace Tests\Feature;

use App\Livewire\Visitors\Desk;
use App\Livewire\Visitors\Index;
use App\Models\Screen;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\VisitorArrived;
use App\Services\Push\Push;
use App\Services\Push\PushTransport;
use App\Services\Visitors\Visitors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Visitors at the front desk: hosts announce them, the desk checks them in and out, the host is told, old records go. */
class VisitorsTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
    }

    private function host(string $name = 'Host Hannah'): User
    {
        return $this->makeUser(['employee'], ['locale' => 'en', 'name' => $name]);
    }

    private function desk(): User
    {
        return $this->makeUser(['employee', 'admin'], ['locale' => 'en', 'name' => 'Desk Dora']); // admins hold every permission
    }

    /** The demo pack's "Front desk" role: visitors.use and visitors.frontdesk, nothing else. */
    private function deskOnly(): User
    {
        return $this->makeUser(['reception'], ['locale' => 'en', 'name' => 'Desk Dora']);
    }

    private function announce(User $host, array $over = []): Visitor
    {
        return app(Visitors::class)->register($host, $over + ['name' => 'Vera Visitor', 'company' => 'ACME', 'expected_on' => '2026-12-14', 'expected_time' => '11:00']);
    }

    // ── Who may do what ───────────────────────────────────────────────────────────────

    public function test_employees_can_announce_visitors_and_see_only_their_own(): void
    {
        $hannah = $this->host();
        $other = $this->host('Other Olga');
        $mine = $this->announce($hannah);
        $this->announce($other, ['name' => 'Secret Sam', 'company' => 'Hidden Ltd']);

        $this->actingAs($hannah)->get('/visitors')->assertOk()->assertSee('Vera Visitor')->assertDontSee('Secret Sam')->assertDontSee('Front desk');
        $this->assertSame($hannah->id, $mine->host_id);
        $this->get('/visitors/desk')->assertForbidden();
    }

    public function test_the_front_desk_sees_everyone_and_the_page_is_closed_to_others(): void
    {
        $this->announce($this->host());
        $this->announce($this->host('Other Olga'), ['name' => 'Secret Sam']);
        $desk = $this->deskOnly();

        $this->actingAs($desk)->get('/visitors/desk')->assertOk()->assertSee('Vera Visitor')->assertSee('Secret Sam')->assertSee('Host Hannah');
        $this->get('/visitors')->assertOk(); // the desk may also announce its own

        $nobody = $this->makeUser([], ['locale' => 'en']);
        $this->actingAs($nobody)->get('/visitors')->assertForbidden();
        $this->get('/visitors/desk')->assertForbidden();
        auth()->logout();
        $this->get('/visitors')->assertRedirect();
    }

    public function test_a_host_cannot_touch_somebody_elses_visitor(): void
    {
        $visitor = $this->announce($this->host('Other Olga'));
        $service = app(Visitors::class);
        $intruder = $this->host('Nosy Nick');

        foreach ([fn () => $service->cancel($intruder, $visitor), fn () => $service->update($intruder, $visitor, ['name' => 'Hacked', 'expected_on' => '2026-12-15']),
            fn () => $service->checkIn($intruder, $visitor)] as $try) {
            try {
                $try();
                $this->fail('should have been refused');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertSame('Vera Visitor', $visitor->fresh()->name);
        $this->assertNull($visitor->fresh()->cancelled_at);
    }

    public function test_a_host_cannot_name_another_host_but_the_desk_can(): void
    {
        $hannah = $this->host();
        $olga = $this->host('Other Olga');
        $own = $this->announce($hannah, ['host_id' => $olga->id]);
        $this->assertSame($hannah->id, $own->host_id, 'a host announces for themselves only');

        $forOlga = $this->announce($this->desk(), ['host_id' => $olga->id]);
        $this->assertSame($olga->id, $forOlga->host_id);

        $this->expectException(ValidationException::class);
        $this->announce($this->desk(), ['host_id' => 999999]);
    }

    // ── Check-in and out ──────────────────────────────────────────────────────────────

    public function test_checking_in_tells_the_host_once_and_checking_out_closes_the_visit(): void
    {
        $hannah = $this->host();
        $visitor = $this->announce($hannah);
        $desk = $this->deskOnly();

        $this->actingAs($desk);
        Livewire::test(Desk::class)->assertSee('Vera Visitor')->call('arrived', $visitor->id)->assertSee('On site');
        $this->assertSame(Visitor::ARRIVED, $visitor->fresh()->status());

        $note = $hannah->notifications()->firstOrFail();
        $this->assertSame('Vera Visitor has arrived', $note->data['title']);
        $this->assertStringContainsString('ACME', $note->data['body']);
        $this->assertSame('visitor_arrived', $note->data['kind']);

        app(Visitors::class)->checkIn($desk, $visitor->fresh()); // a second tap changes nothing and tells nobody again
        $this->assertSame(1, $hannah->notifications()->count());

        Livewire::test(Desk::class)->call('left', $visitor->id);
        $this->assertSame(Visitor::LEFT, $visitor->fresh()->status());
        $this->assertNotNull($visitor->fresh()->left_at);
    }

    public function test_the_arrival_is_also_pushed_to_the_hosts_phone(): void
    {
        $hannah = $this->host();
        $visitor = $this->announce($hannah);
        $sent = [];
        $this->app->instance(PushTransport::class, new class($sent) implements PushTransport
        {
            public function __construct(public array &$sent) {}

            public function deliver(iterable $subs, string $payload): array
            {
                $this->sent[] = $payload;

                return collect($subs)->mapWithKeys(fn ($s) => [$s->id => 'ok'])->all();
            }
        });
        $this->app->forgetInstance(Push::class);
        app(Push::class)->subscribe($hannah, 'https://fcm.googleapis.com/fcm/send/a', 'k', 'a');

        app(Visitors::class)->checkIn($this->deskOnly(), $visitor);

        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Vera Visitor has arrived', $sent[0]);
    }

    public function test_only_the_desk_checks_people_in_and_cancelled_visits_cannot_arrive(): void
    {
        $visitor = $this->announce($this->host());
        $service = app(Visitors::class);
        try {
            $service->checkIn($visitor->host, $visitor);
            $this->fail('a host cannot check their own visitor in');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $service->cancel($visitor->host, $visitor);
        $this->expectException(HttpException::class);
        $service->checkIn($this->deskOnly(), $visitor->fresh());
    }

    public function test_a_walk_in_is_written_down_and_checked_in_at_once(): void
    {
        $olga = $this->host('Other Olga');
        $desk = $this->deskOnly();

        $this->actingAs($desk);
        Livewire::test(Desk::class)->call('openSheet')
            ->set('name', 'Walter Walkin')->set('hostId', $olga->id)->set('arrivedNow', true)->call('saveVisitor')->assertHasNoErrors();

        $visitor = Visitor::firstWhere('name', 'Walter Walkin');
        $this->assertSame([Visitor::ARRIVED, $olga->id], [$visitor->status(), $visitor->host_id]);
        $this->assertSame(1, $olga->notifications()->count());
    }

    public function test_checking_in_by_mistake_can_be_undone(): void
    {
        $visitor = $this->announce($this->host());
        $desk = $this->deskOnly();
        app(Visitors::class)->checkIn($desk, $visitor);
        app(Visitors::class)->undoCheckIn($desk, $visitor->fresh());

        $this->assertSame(Visitor::EXPECTED, $visitor->fresh()->status());
    }

    // ── The host's page ───────────────────────────────────────────────────────────────

    public function test_a_host_announces_edits_and_cancels(): void
    {
        $hannah = $this->host();
        $this->actingAs($hannah);

        Livewire::test(Index::class)->call('openSheet')
            ->set('name', 'Vera Visitor')->set('company', 'ACME')->set('date', '2026-12-15')->set('time', '10:30')->set('plate', 'iab 1234')->call('saveVisitor')->assertHasNoErrors();
        $visitor = Visitor::firstOrFail();
        $this->assertSame([$hannah->id, 'IAB 1234', '10:30', '2026-12-15'], [$visitor->host_id, $visitor->plate, $visitor->expected_time, $visitor->expected_on->format('Y-m-d')]);

        Livewire::test(Index::class)->call('openSheet', $visitor->id)->assertSet('name', 'Vera Visitor')->set('name', 'Vera V. Visitor')->call('saveVisitor');
        $this->assertSame('Vera V. Visitor', $visitor->fresh()->name);

        Livewire::test(Index::class)->assertSee('Vera V. Visitor')->call('cancel', $visitor->id)->assertDontSee('Vera V. Visitor');
        $this->assertNotNull($visitor->fresh()->cancelled_at);
    }

    public function test_arrived_visits_can_no_longer_be_changed_by_the_host(): void
    {
        $hannah = $this->host();
        $visitor = $this->announce($hannah);
        app(Visitors::class)->checkIn($this->deskOnly(), $visitor);

        $this->actingAs($hannah);
        Livewire::test(Index::class)->call('openSheet', $visitor->id)->assertForbidden();
    }

    public function test_the_form_checks_what_it_is_given(): void
    {
        $this->actingAs($this->host());
        $sheet = fn () => Livewire::test(Index::class)->call('openSheet');

        $sheet()->set('name', '')->call('saveVisitor')->assertHasErrors('name');
        $sheet()->set('name', 'X')->set('date', 'tomorrow')->call('saveVisitor')->assertHasErrors('date');
        $sheet()->set('name', 'X')->set('date', '2026-12-13')->call('saveVisitor')->assertHasErrors('date'); // yesterday
        $sheet()->set('name', 'X')->set('date', '2028-01-01')->call('saveVisitor')->assertHasErrors('date'); // more than a year ahead
        $sheet()->set('name', 'X')->set('date', '2026-12-14')->set('time', '25:00')->call('saveVisitor')->assertHasErrors('time');
        $sheet()->set('name', str_repeat('x', 161))->call('saveVisitor')->assertHasErrors('name');
        $this->assertSame(0, Visitor::count());
    }

    public function test_a_person_cannot_queue_up_an_unlimited_number_of_visitors(): void
    {
        $hannah = $this->host();
        foreach (range(1, Visitors::MAX_UPCOMING) as $i) {
            $this->announce($hannah, ['name' => "V$i"]);
        }
        $this->expectException(ValidationException::class);
        $this->announce($hannah, ['name' => 'One too many']);
    }

    public function test_html_in_visitor_details_is_shown_as_text(): void
    {
        $hannah = $this->host();
        $this->announce($hannah, ['name' => '<script>alert(1)</script>', 'company' => '<b>Evil</b>', 'notes' => '<img src=x onerror=alert(2)>']);

        $this->actingAs($hannah)->get('/visitors')->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x', false)->assertSee('&lt;script&gt;', false);
    }

    // ── The front desk's page ─────────────────────────────────────────────────────────

    public function test_the_desk_pages_through_days_and_ignores_a_bad_day(): void
    {
        $this->announce($this->host(), ['name' => 'Tuesday Tom', 'expected_on' => '2026-12-15']);
        $this->actingAs($this->deskOnly());

        Livewire::withQueryParams(['day' => 'nonsense'])->test(Desk::class)->assertSet('day', '2026-12-14')->assertDontSee('Tuesday Tom')
            ->call('go', 'next')->assertSet('day', '2026-12-15')->assertSee('Tuesday Tom')->call('go', 'today')->assertSet('day', '2026-12-14');
    }

    public function test_the_desk_can_search_by_name_company_or_host(): void
    {
        $this->announce($this->host('Host Hannah'), ['name' => 'Alpha Visitor', 'company' => 'Zebra Corp']);
        $this->announce($this->host('Other Olga'), ['name' => 'Beta Visitor', 'company' => 'Yak Ltd']);
        $this->actingAs($this->deskOnly());

        Livewire::test(Desk::class)->set('find', 'zebra')->assertSee('Alpha Visitor')->assertDontSee('Beta Visitor')
            ->set('find', 'Olga')->assertSee('Beta Visitor')->assertDontSee('Alpha Visitor');
    }

    // ── Home, wall display, retention ─────────────────────────────────────────────────

    public function test_the_home_page_shows_a_host_their_visitors_today_and_nothing_when_there_are_none(): void
    {
        $hannah = $this->host();
        $this->actingAs($hannah)->get('/')->assertOk()->assertDontSee('Visitors today');

        $this->announce($hannah);
        $this->get('/')->assertOk()->assertSee('Visitors today')->assertSee('Vera Visitor');
    }

    public function test_the_wall_display_welcomes_todays_visitors_without_saying_who_they_visit(): void
    {
        $hannah = $this->host();
        $this->announce($hannah, ['name' => 'Vera Visitor', 'company' => 'ACME']);
        $this->announce($hannah, ['name' => 'Yesterday Yuri', 'expected_on' => '2026-12-15']);
        $gone = $this->announce($hannah, ['name' => 'Gone Greg']);
        $desk = $this->deskOnly();
        app(Visitors::class)->checkIn($desk, $gone);
        app(Visitors::class)->checkOut($desk, $gone->fresh());
        $cancelled = $this->announce($hannah, ['name' => 'Cancelled Carl']);
        app(Visitors::class)->cancel($hannah, $cancelled);

        $screen = Screen::create(['name' => 'Lobby', 'slides' => ['visitors'], 'seconds' => 10, 'locale' => 'en'])->fresh();
        $this->get($screen->displayUrl())->assertOk()->assertSee('Vera Visitor')->assertSee('ACME')
            ->assertDontSee('Host Hannah')->assertDontSee('Yesterday Yuri')->assertDontSee('Gone Greg')->assertDontSee('Cancelled Carl');

        $empty = Screen::create(['name' => 'Empty', 'slides' => ['visitors', 'rooms_now'], 'seconds' => 10, 'locale' => 'en'])->fresh();
        Visitor::query()->delete();
        $this->get($empty->displayUrl())->assertOk()->assertDontSee('data-slide="visitors"', false);
    }

    public function test_old_visitor_records_are_deleted(): void
    {
        $hannah = $this->host();
        $old = $this->announce($hannah, ['name' => 'Old Ollie', 'expected_on' => '2026-12-14']);
        $old->update(['expected_on' => Carbon::now()->subDays(100)->format('Y-m-d')]);
        $recent = $this->announce($hannah, ['name' => 'Recent Rita']);
        $recent->update(['expected_on' => Carbon::now()->subDays(30)->format('Y-m-d')]);

        $this->artisan('visitors:purge')->assertSuccessful();

        $this->assertNull(Visitor::find($old->id));
        $this->assertNotNull(Visitor::find($recent->id));

        $threeDays = $this->announce($hannah, ['name' => 'Three Days Thea']);
        $threeDays->update(['expected_on' => Carbon::now()->subDays(3)->format('Y-m-d')]);
        config(['portal.visitors.retention_days' => 1]); // never below a week: a typo must not wipe the book
        $this->artisan('visitors:purge')->assertSuccessful();
        $this->assertNotNull(Visitor::find($threeDays->id));
        $this->assertNull(Visitor::find($recent->id), 'but a week is a week');
    }

    public function test_the_notification_is_in_the_hosts_language(): void
    {
        $greek = $this->makeUser(['employee'], ['locale' => 'el']);
        $visitor = $this->announce($greek);
        app(Visitors::class)->checkIn($this->deskOnly(), $visitor);

        $this->assertStringContainsString('Έφτασε', $greek->notifications()->firstOrFail()->data['title']);
        $this->assertInstanceOf(VisitorArrived::class, new VisitorArrived($visitor));
    }
}
