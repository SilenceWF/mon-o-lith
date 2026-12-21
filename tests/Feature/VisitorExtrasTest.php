<?php

namespace Tests\Feature;

use App\Livewire\Admin\Privacy as PrivacyPage;
use App\Livewire\Admin\Settings as SettingsPage;
use App\Livewire\Visitors\Desk;
use App\Livewire\Visitors\Index;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Assets\Qr;
use App\Services\Privacy\ErasureLedger;
use App\Services\Privacy\Offboarding;
use App\Services\Search\Search;
use App\Services\Visitors\Briefing;
use App\Services\Visitors\Invitations;
use App\Services\Visitors\Visitors;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.1.6: passes for several days, the badge, and the site safety briefing. Today is Monday 14 December 2026. */
class VisitorExtrasTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
    }

    private function host(string $name = 'Host Hannah'): User
    {
        return $this->makeUser(['employee'], ['locale' => 'en', 'name' => $name]);
    }

    private function desk(): User
    {
        return $this->makeUser(['reception'], ['locale' => 'en', 'name' => 'Desk Dora']);
    }

    private function pass(User $host, array $over = []): Visitor
    {
        return app(Visitors::class)->register($host, $over + [
            'name' => 'Carl Contractor', 'company' => 'Cables Ltd', 'phone' => '+30 210 7654321', 'plate' => 'KAZ9876', 'notes' => 'Bring the ladder',
            'expected_on' => '2026-12-14', 'until' => '2026-12-18', 'expected_time' => '08:00',
        ]);
    }

    private function days(Visitor $v): array
    {
        return $v->days()->orderBy('expected_on')->get()->map(fn (Visitor $d) => $d->expected_on->format('m-d').($d->cancelled_at ? 'x' : ''))->all();
    }

    private function briefing(?string $en = 'Follow the green signs to the exit. Wear your badge.', ?string $el = 'Ακολουθήστε τις πράσινες πινακίδες.'): void
    {
        $settings = app(Settings::class);
        $company = (array) $settings->get('company', []);
        $company['visitor_briefing'] = array_filter(['en' => $en, 'el' => $el]);
        $settings->set('company', $company);
    }

    // ── Passes ────────────────────────────────────────────────────────────────────────

    public function test_a_pass_is_one_visit_per_day_that_share_one_ticket(): void
    {
        $v = $this->pass($this->host());

        $this->assertSame(['12-14', '12-15', '12-16', '12-17', '12-18'], $this->days($v));
        $rows = $v->days()->get();
        $this->assertCount(1, $rows->pluck('token')->unique());
        $this->assertCount(1, $rows->pluck('code')->unique());
        $this->assertCount(1, $rows->pluck('pass_id')->unique());
        $this->assertSame('2026-12-18', $v->pass_until->format('Y-m-d'));
        $this->assertTrue($v->isPass());
    }

    public function test_one_day_is_not_a_pass(): void
    {
        $same = $this->pass($this->host(), ['until' => '2026-12-14']);
        $none = $this->pass($this->host(), ['until' => null]);

        $this->assertFalse($same->isPass());
        $this->assertFalse($none->isPass());
        $this->assertNotSame($same->token, $none->token);
    }

    public function test_a_pass_can_skip_weekends(): void
    {
        $with = $this->pass($this->host(), ['until' => '2026-12-21', 'weekdays_only' => true]);
        $without = $this->pass($this->host(), ['until' => '2026-12-21', 'weekdays_only' => false]);

        $this->assertSame(['12-14', '12-15', '12-16', '12-17', '12-18', '12-21'], $this->days($with));
        $this->assertCount(8, $without->days()->get());
    }

    public function test_a_pass_with_bad_days_is_refused_with_a_message_on_the_last_day_field(): void
    {
        $host = $this->host();
        $cases = [
            [['expected_on' => '2026-12-14', 'until' => '2026-12-13'], 'cannot be before the first'],
            [['expected_on' => '2026-12-19', 'until' => '2026-12-20', 'weekdays_only' => true], 'No weekday'],
            [['expected_on' => '2026-12-14', 'until' => '2027-03-01'], 'at most 62 days'],
        ];
        foreach ($cases as [$data, $message]) {
            try {
                $this->pass($host, $data);
                $this->fail('Expected a validation error: '.$message);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('until', $e->errors());
                $this->assertStringContainsString($message, $e->errors()['until'][0]);
            }
        }
        $this->assertSame(0, Visitor::count(), 'nothing is saved when the pass is refused');
    }

    public function test_the_ticket_shows_the_day_that_matters_and_the_whole_range(): void
    {
        $v = $this->pass($this->host());

        $this->withSession(['locale' => 'en'])->get('/v/'.$v->token)->assertOk()->assertSee('Carl Contractor')->assertSee('Valid 14 Dec – 18 Dec');

        $this->travelTo(now()->addDays(2)); // Wednesday: that day's visit is the one that counts
        $this->assertSame('2026-12-16', Visitor::ticketRow($v->token)->expected_on->format('Y-m-d'));
        $this->travelTo(now()->addDays(10)); // after the pass: the last day
        $this->assertSame('2026-12-18', Visitor::ticketRow($v->token)->expected_on->format('Y-m-d'));
        $this->get('/v/'.$v->token)->assertOk()->assertSee('no longer valid');
    }

    public function test_the_desk_checks_in_a_pass_day_by_day(): void
    {
        $desk = $this->desk();
        $v = $this->pass($this->host());
        $monday = $v->days()->whereDate('expected_on', '2026-12-14')->first();

        Livewire::actingAs($desk)->test(Desk::class)->assertSee('Carl Contractor')->call('arrived', $monday->id)->call('left', $monday->id);

        $tuesday = $v->days()->whereDate('expected_on', '2026-12-15')->first();
        $this->assertNull($tuesday->arrived_at, 'the next day starts again as expected');
        Livewire::actingAs($desk)->test(Desk::class, ['day' => '2026-12-15'])->assertSee('Carl Contractor')->assertSee('Expected');
    }

    public function test_the_host_sees_one_card_for_a_pass_and_can_cancel_what_is_left_of_it(): void
    {
        $host = $this->host();
        $v = $this->pass($host);
        $monday = $v->days()->whereDate('expected_on', '2026-12-14')->first();
        app(Visitors::class)->checkIn($this->desk(), $monday);

        $page = Livewire::actingAs($host)->test(Index::class);
        $this->assertSame(1, substr_count($page->html(), 'wire:key="v-'), 'five days, one card');
        $page->assertSee('Pass');

        $page->call('cancelPass', $v->id);

        $this->assertSame(['12-14', '12-15x', '12-16x', '12-17x', '12-18x'], $this->days($v), 'the day he arrived on stays');
        $this->assertNotNull(AuditLog::where('action', 'visitor.cancelled')->first());
    }

    public function test_a_pass_can_be_extended_and_shortened_but_days_that_happened_are_kept(): void
    {
        $host = $this->host();
        $service = app(Visitors::class);
        $v = $this->pass($host);
        $service->checkIn($this->desk(), $v->days()->whereDate('expected_on', '2026-12-14')->first());

        $service->update($host, $v, ['name' => 'Carl Contractor', 'expected_on' => '2026-12-14', 'until' => '2026-12-22', 'weekdays_only' => true]);
        $this->assertSame(['12-14', '12-15', '12-16', '12-17', '12-18', '12-21', '12-22'], $this->days($v));
        $this->assertCount(1, $v->days()->pluck('token')->unique(), 'new days use the same ticket');

        $service->update($host, $v, ['name' => 'Carl Contractor', 'company' => 'Wires Ltd', 'expected_on' => '2026-12-14', 'until' => '2026-12-15']);
        $this->assertSame(['12-14', '12-15', '12-16x', '12-17x', '12-18x', '12-21x', '12-22x'], $this->days($v));
        $this->assertSame('Wires Ltd', $v->days()->whereDate('expected_on', '2026-12-15')->first()->company, 'details go to the days still to come');
    }

    public function test_a_pass_counts_once_towards_the_limit_of_expected_visitors(): void
    {
        $host = $this->host();
        $this->pass($host, ['until' => '2026-12-30']); // 17 days, one visitor
        for ($i = 1; $i < Visitors::MAX_UPCOMING; $i++) {
            Visitor::create(['name' => "V$i", 'host_id' => $host->id, 'expected_on' => '2026-12-15']);
        }

        $this->expectException(ValidationException::class);
        $this->pass($host, ['name' => 'One too many', 'until' => null]);
    }

    public function test_search_and_the_leaver_checklist_count_a_pass_once(): void
    {
        $host = $this->host();
        $this->pass($host);

        $found = collect(app(Search::class)->find($host, 'Carl'))->where('group', 'visitors');
        $this->assertCount(1, $found);

        $host->update(['is_active' => false]);
        $items = collect(app(Offboarding::class)->for($host->fresh()))->keyBy('key');
        $this->assertSame(1, $items['visitors']['count']);
        $this->assertSame(['Carl Contractor · Cables Ltd'], $items['visitors']['names']);
    }

    public function test_forgetting_a_visitor_forgets_every_day_of_their_pass(): void
    {
        $v = $this->pass($this->host());
        $ids = $v->days()->pluck('id')->all();

        Livewire::actingAs($this->makeUser(['admin'], ['locale' => 'en']))->test(PrivacyPage::class)
            ->set('findVisitor', 'Contractor')->assertSee('Carl Contractor')->call('eraseVisitor', $ids[2]);

        $this->assertSame(0, Visitor::count());
        $entry = AuditLog::where('action', 'privacy.visitor_erased')->firstOrFail();
        $this->assertSame(5, $entry->metadata['days']);
        $this->assertStringNotContainsString('Carl', json_encode($entry->metadata));
        $erased = collect(app(ErasureLedger::class)->entries())->where('type', ErasureLedger::VISITOR)->pluck('id')->all();
        foreach ($ids as $id) {
            $this->assertContains($id, $erased, 'every day is on the list that a restore replays');
        }
    }

    // ── Badges ────────────────────────────────────────────────────────────────────────

    public function test_a_badge_has_what_a_visitor_wears_and_nothing_private(): void
    {
        $host = $this->host();
        $v = $this->pass($host);

        $html = $this->actingAs($host)->withSession(['locale' => 'en'])->get(route('visitors.badge', $v))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')->assertSee('Carl Contractor')->assertSee('Cables Ltd')->assertSee('Host Hannah')
            ->assertSee('Mon 14 Dec 2026')->assertSee('Fri 18 Dec 2026')->assertSee($v->codeLabel())->assertSee('<svg', false)->getContent();

        foreach (['KAZ9876', '7654321', 'Bring the ladder'] as $private) {
            $this->assertStringNotContainsString($private, $html);
        }
        $this->assertStringContainsString(app(Qr::class)->svg(app(Invitations::class)->url($v), 220, 'QR code of the visitor\'s ticket'), $html, 'the QR code leads to the ticket');
    }

    public function test_only_people_who_may_see_the_visit_get_its_badge(): void
    {
        $host = $this->host();
        $v = $this->pass($host);

        $this->get(route('visitors.badge', $v))->assertRedirect('/login');
        $this->actingAs($this->host('Other Olga'))->get(route('visitors.badge', $v))->assertForbidden();
        $this->actingAs($this->desk())->get(route('visitors.badge', $v))->assertOk();

        app(Visitors::class)->cancelPass($host, $v);
        $this->actingAs($host)->get(route('visitors.badge', $v))->assertForbidden();
    }

    public function test_the_sheet_of_badges_is_for_the_front_desk_and_lists_who_is_still_around(): void
    {
        $host = $this->host();
        $this->pass($host);
        $gone = app(Visitors::class)->register($host, ['name' => 'Gone Gary', 'expected_on' => '2026-12-14']);
        app(Visitors::class)->register($host, ['name' => 'Cancelled Cleo', 'expected_on' => '2026-12-14']);
        Visitor::where('name', 'Cancelled Cleo')->update(['cancelled_at' => now()]);
        $desk = $this->desk();
        app(Visitors::class)->checkIn($desk, $gone);
        app(Visitors::class)->checkOut($desk, $gone);

        $this->actingAs($host)->get(route('visitors.badges'))->assertForbidden();
        $this->actingAs($desk)->get(route('visitors.badges', ['day' => '2026-12-14']))->assertOk()
            ->assertSee('Carl Contractor')->assertDontSee('Gone Gary')->assertDontSee('Cancelled Cleo');
        $this->actingAs($desk)->get(route('visitors.badges', ['day' => 'not-a-day']))->assertOk()->assertSee('Carl Contractor');
    }

    // ── Safety briefing ───────────────────────────────────────────────────────────────

    public function test_without_a_briefing_text_the_feature_is_off(): void
    {
        $this->briefing(null, null);
        $v = $this->pass($this->host());

        $this->assertSame(Briefing::NONE, app(Briefing::class)->status($v));
        $this->withSession(['locale' => 'en'])->get('/v/'.$v->token)->assertOk()->assertDontSee('Safety briefing');
        $this->post('/v/'.$v->token.'/briefing')->assertNotFound();
    }

    public function test_the_visitor_reads_the_briefing_on_the_ticket_once_for_every_day_of_the_pass(): void
    {
        $this->briefing();
        $v = $this->pass($this->host());

        $this->withSession(['locale' => 'en'])->get('/v/'.$v->token)->assertOk()->assertSee('Safety briefing')->assertSee('Follow the green signs')->assertSee('I have read the briefing');
        $this->post('/v/'.$v->token.'/briefing')->assertRedirect('/v/'.$v->token);

        foreach ($v->days()->get() as $day) {
            $this->assertNotNull($day->briefing_ack_at);
            $this->assertSame('self', $day->briefing_via);
            $this->assertSame(app(Briefing::class)->version(), $day->briefing_hash);
        }
        $this->assertSame(Briefing::READ, app(Briefing::class)->status($v->fresh()));
        $this->withSession(['locale' => 'en'])->get('/v/'.$v->token)->assertSee('You read the briefing on')->assertDontSee('I have read the briefing');
        $this->assertSame('visitor.briefing', AuditLog::latest('id')->first()->action);
    }

    public function test_the_briefing_is_shown_in_the_language_of_the_visitor(): void
    {
        $this->briefing();
        $v = $this->pass($this->host());

        $this->get('/v/'.$v->token)->assertOk()->assertSee('Ακολουθήστε τις πράσινες πινακίδες')->assertDontSee('Follow the green signs');
    }

    public function test_a_changed_briefing_must_be_read_again(): void
    {
        $this->briefing();
        $v = $this->pass($this->host());
        $this->post('/v/'.$v->token.'/briefing');
        $this->assertSame(Briefing::READ, app(Briefing::class)->status($v->fresh()));

        $this->briefing('A new rule: no phones in the lab.', 'Νέος κανόνας.');

        $this->assertSame(Briefing::OLD, app(Briefing::class)->status($v->fresh()));
        $this->withSession(['locale' => 'en'])->get('/v/'.$v->token)->assertSee('has changed since you read it')->assertSee('I have read the briefing');
    }

    public function test_a_cancelled_visit_has_no_briefing_to_read(): void
    {
        $this->briefing();
        $host = $this->host();
        $v = app(Visitors::class)->register($host, ['name' => 'Vera', 'expected_on' => '2026-12-15']);
        app(Visitors::class)->cancel($host, $v);

        $this->post('/v/'.$v->token.'/briefing')->assertNotFound();
        $this->assertNull($v->fresh()->briefing_ack_at);
        $this->post('/v/'.str_repeat('a', 32).'/briefing')->assertNotFound();
    }

    public function test_the_front_desk_sees_who_has_read_it_and_can_mark_it_as_given(): void
    {
        $this->briefing();
        $host = $this->host();
        $read = $this->pass($host);
        $unread = app(Visitors::class)->register($host, ['name' => 'Unread Uma', 'expected_on' => '2026-12-14']);
        $this->post('/v/'.$read->token.'/briefing');

        app()->setLocale('en'); // a Livewire test does not run the locale middleware again
        $desk = Livewire::actingAs($this->desk())->test(Desk::class);
        $desk->assertSee('Briefing read')->assertSee('Briefing not read');

        $desk->call('briefed', $unread->id);
        $this->assertSame('desk', $unread->fresh()->briefing_via);
        $this->assertSame(Briefing::READ, app(Briefing::class)->status($unread->fresh()));
        $desk->assertDontSee('Briefing not read');
    }

    public function test_only_the_front_desk_marks_a_briefing_as_given(): void
    {
        $this->briefing();
        $host = $this->host();
        $v = $this->pass($host);

        Livewire::actingAs($host)->test(Desk::class)->assertForbidden();
        $this->assertNull($v->fresh()->briefing_ack_at);
    }

    public function test_the_briefing_text_is_set_in_settings_per_language(): void
    {
        Livewire::actingAs($this->makeUser(['admin'], ['locale' => 'en']))->test(SettingsPage::class)
            ->set('visitorBriefing.en', 'Exits are left and right.')->set('visitorBriefing.el', 'Οι έξοδοι είναι αριστερά και δεξιά.')->call('saveCompany')->assertHasNoErrors();

        $this->assertSame('Exits are left and right.', setting('company.visitor_briefing.en'));
        $this->assertTrue(app(Briefing::class)->exists());
    }
}
