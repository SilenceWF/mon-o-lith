<?php

namespace Tests\Feature;

use App\Livewire\Admin\ConnectedApps;
use App\Livewire\Announcements\Banner;
use App\Livewire\MyDay\Show as MyDayPage;
use App\Livewire\Notifications;
use App\Models\AppAlert;
use App\Models\AuditLog;
use App\Models\ConnectedApp;
use App\Models\User;
use App\Services\Alerts\Alerts;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\PersonalData;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.1.11: other apps (training…) tell a person here that something waits for them there. Signed calls; almost nothing kept. */
class ConnectedAppsTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    private string $secret = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
        app()->setLocale('en');
    }

    private function app_(): ConnectedApp
    {
        if ($app = ConnectedApp::where('key', 'training')->first()) {
            return $app;
        }
        [$app, $this->secret] = app(Alerts::class)->connect('Training', 'training');

        return $app;
    }

    private function person(string $email = 'nina@example.test', array $over = []): User
    {
        return $this->makeUser(['employee'], $over + ['email' => $email, 'locale' => 'en', 'name' => 'Nina']);
    }

    private function alert(string $email = 'nina@example.test', array $over = []): array
    {
        return $over + ['email' => $email, 'reference' => 'training-due', 'title' => ['en' => 'Security training is due', 'el' => 'Εκκρεμεί εκπαίδευση'], 'url' => 'https://training.example.test/', 'due_on' => '2027-01-15'];
    }

    private function send(array $payload, ?string $secret = null, ?int $at = null, string $key = 'training', ?string $signature = null): TestResponse
    {
        $this->app_();
        $body = json_encode($payload);
        $at ??= now()->timestamp;
        $headers = ['X-Hub-App' => $key, 'X-Hub-Timestamp' => (string) $at, 'X-Hub-Signature' => $signature ?? Alerts::signature($secret ?? $this->secret, $at, $body), 'Content-Type' => 'application/json', 'Accept' => 'application/json'];

        return $this->call('POST', '/integrations/alerts', [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    private function replace(array ...$alerts): TestResponse
    {
        return $this->send(['mode' => 'replace', 'alerts' => array_values($alerts)]);
    }

    // ── Signing ───────────────────────────────────────────────────────────────────────

    public function test_a_signed_call_stores_the_notice_for_the_person_with_that_address(): void
    {
        $nina = $this->person();

        $this->replace($this->alert('NINA@example.test'), $this->alert('nobody@example.test'))
            ->assertOk()->assertJson(['ok' => true, 'app' => 'training', 'received' => 2, 'matched' => 1, 'created' => 1, 'unknown' => 1]);

        $this->assertSame(1, AppAlert::count());
        $row = AppAlert::first();
        $this->assertSame($nina->id, $row->user_id);
        $this->assertSame('2027-01-15', $row->due_on->format('Y-m-d'));
        $this->assertTrue($row->expires_at->isSameDay(now()->addDays(14)));
    }

    public function test_calls_that_are_not_signed_properly_are_refused_the_same_way(): void
    {
        $this->app_();
        $this->person();
        $payload = ['mode' => 'replace', 'alerts' => [$this->alert()]];

        $this->send($payload, secret: 'wrong')->assertStatus(401);
        $this->send($payload, at: now()->timestamp - 301)->assertStatus(401);
        $this->send($payload, at: now()->timestamp + 301)->assertStatus(401);
        $this->send($payload, key: 'unknown')->assertStatus(401);
        $this->send($payload, signature: 'sha256=abc')->assertStatus(401);
        $this->post('/integrations/alerts', [])->assertStatus(401);
        $this->assertSame(0, AppAlert::count());

        app(Alerts::class)->setEnabled($this->app_(), false);
        $this->send($payload)->assertStatus(401);
    }

    public function test_a_body_changed_after_signing_is_refused(): void
    {
        $this->app_();
        $at = now()->timestamp;
        $signature = Alerts::signature($this->secret, $at, json_encode(['mode' => 'replace', 'alerts' => []]));

        $this->send(['mode' => 'replace', 'alerts' => [$this->alert()]], at: $at, signature: $signature)->assertStatus(401);
    }

    public function test_the_endpoint_needs_no_session_and_no_csrf_token(): void
    {
        $this->app_();

        $this->send(['mode' => 'merge', 'alerts' => []])->assertOk()->assertCookieMissing(config('session.cookie'));
    }

    public function test_wrong_content_is_explained_and_nothing_is_stored(): void
    {
        $this->person();

        $this->send(['mode' => 'later', 'alerts' => []])->assertStatus(422)->assertJsonPath('error', 'invalid');
        $this->replace($this->alert(over: ['url' => 'javascript:alert(1)']))->assertStatus(422);
        $this->replace($this->alert(over: ['reference' => 'has space']))->assertStatus(422);
        $this->replace($this->alert(over: ['title' => ['en' => str_repeat('x', 161)]]))->assertStatus(422);
        $this->replace($this->alert(over: ['title' => '']))->assertStatus(422);
        $this->replace($this->alert(over: ['due_on' => '15/01/2027']))->assertStatus(422);
        $this->assertSame(0, AppAlert::count());
    }

    // ── Keeping in step ───────────────────────────────────────────────────────────────

    public function test_replace_ends_what_the_app_no_longer_lists_and_merge_only_what_it_says(): void
    {
        $nina = $this->person();
        $omar = $this->person('omar@example.test');
        $this->replace($this->alert(), $this->alert('omar@example.test'))->assertJsonPath('created', 2);

        // merge: Omar finished; Nina stays
        $this->send(['mode' => 'merge', 'alerts' => [], 'remove' => [['email' => 'omar@example.test', 'reference' => 'training-due']]])->assertJsonPath('removed', 1);
        $this->assertSame([$nina->id], AppAlert::pluck('user_id')->all());

        // replace with nothing: everybody is done
        $this->replace()->assertJsonPath('removed', 1);
        $this->assertSame(0, AppAlert::count());
        $this->assertSame(0, $omar->notifications()->count());
        $this->assertSame(0, $nina->notifications()->count(), 'the bell entry goes with the notice: no history');
    }

    public function test_one_app_cannot_touch_another_apps_notices(): void
    {
        $this->person();
        $this->replace($this->alert());
        [$expenses, $expenseSecret] = app(Alerts::class)->connect('Expenses', 'expenses');

        $this->send(['mode' => 'replace', 'alerts' => []], secret: $expenseSecret, key: 'expenses')->assertOk()->assertJsonPath('removed', 0);
        $this->assertSame(1, AppAlert::count());
        $this->assertNotNull($expenses);
    }

    public function test_a_person_is_told_once_and_not_again_when_the_app_confirms(): void
    {
        $nina = $this->person();
        $this->replace($this->alert());
        $this->replace($this->alert())->assertJsonPath('created', 0)->assertJsonPath('updated', 0);
        $this->replace($this->alert(over: ['due_on' => '2027-01-31']))->assertJsonPath('updated', 1);

        $this->assertSame(1, $nina->notifications()->count());
        $note = $nina->notifications()->first();
        $this->assertSame('app_alert', $note->data['kind']);
        $this->assertSame('Security training is due', $note->data['title']);
        $this->assertStringContainsString('Training', $note->data['body']);
        $this->assertStringContainsString('15/01/2027', $note->data['body']);
    }

    public function test_an_unconfirmed_notice_goes_after_two_weeks(): void
    {
        $nina = $this->person();
        $this->replace($this->alert());
        $this->travelTo(now()->addDays(15));

        $this->assertSame([], app(Alerts::class)->openFor($nina)->all(), 'not shown even before it is deleted');
        Artisan::call('privacy:prune');
        $this->assertSame(0, AppAlert::count());
        $this->assertSame(0, $nina->notifications()->count());
    }

    public function test_the_bell_opens_the_other_app_at_its_own_address(): void
    {
        $nina = $this->person();
        $this->replace($this->alert());
        $id = $nina->notifications()->first()->id;

        Livewire::actingAs($nina)->test(Notifications::class)->call('open', $id)->assertRedirect('https://training.example.test/');
    }

    // ── What the person sees ──────────────────────────────────────────────────────────

    public function test_the_banner_shows_it_until_closed_for_the_day(): void
    {
        $nina = $this->person();
        $this->replace($this->alert());

        $banner = Livewire::actingAs($nina)->test(Banner::class)->assertSee('Security training is due')->assertSee('due by 15/01/2027')->assertSee('https://training.example.test/', false);
        $banner->call('dismissAlert', AppAlert::first()->id)->assertDontSee('Security training is due');

        $this->travelTo(now()->addDay());
        Livewire::actingAs($nina)->test(Banner::class)->assertSee('Security training is due');
    }

    public function test_overdue_notices_say_so(): void
    {
        $nina = $this->person();
        $this->replace($this->alert(over: ['due_on' => '2026-12-01']));

        Livewire::actingAs($nina)->test(Banner::class)->assertSee('overdue since 01/12/2026');
    }

    public function test_nobody_else_sees_it_and_nobody_else_can_close_it(): void
    {
        $this->person();
        $other = $this->person('omar@example.test');
        $this->replace($this->alert());

        Livewire::actingAs($other)->test(Banner::class)->assertDontSee('Security training is due');
        $this->expectException(ModelNotFoundException::class);
        app(Alerts::class)->dismissForToday($other, AppAlert::first()->id);
    }

    public function test_it_is_in_my_day_among_what_needs_me(): void
    {
        $nina = $this->person();
        $this->replace($this->alert());

        Livewire::actingAs($nina)->test(MyDayPage::class)->assertSee('Security training is due')->assertSee('Training');
    }

    public function test_a_person_can_switch_off_the_bell_but_the_notice_stays(): void
    {
        $nina = $this->person();
        $nina->setPref('notify.kinds.app_alert.bell', false);
        $nina->setPref('notify.kinds.app_alert.push', false);

        $this->replace($this->alert());

        $this->assertSame(0, $nina->notifications()->count());
        Livewire::actingAs($nina->fresh())->test(Banner::class)->assertSee('Security training is due');
    }

    // ── Settings ──────────────────────────────────────────────────────────────────────

    public function test_an_administrator_connects_an_app_and_sees_its_secret_once(): void
    {
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $page = Livewire::actingAs($admin)->test(ConnectedApps::class)->set('name', 'Training')->call('add')->assertHasNoErrors();

        $secret = $page->get('secret');
        $this->assertStringStartsWith('hub_', $secret);
        $page->assertSee($secret)->assertSee('training');
        $app = ConnectedApp::firstOrFail();
        $this->assertNotSame($secret, $app->secret, 'stored encrypted');
        $this->assertNull(Livewire::actingAs($admin)->test(ConnectedApps::class)->get('secret'), 'not shown again');
        $this->assertStringNotContainsString($secret, json_encode(AuditLog::all()->pluck('metadata')));
    }

    public function test_the_card_says_why_a_call_was_refused_until_one_succeeds(): void
    {
        app()->setLocale('en');
        $payload = ['mode' => 'merge', 'alerts' => []];
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $card = fn () => Livewire::actingAs($admin)->test(ConnectedApps::class);

        $this->send($payload, secret: 'not-the-secret-at-all')->assertStatus(401)->assertExactJson(['error' => 'unauthorised']);
        $card()->assertSee('the secret does not match');

        $this->send($payload, at: now()->timestamp - 900)->assertStatus(401);
        $card()->assertSee('15 minutes apart');

        $this->send($payload, key: 'dryfo-learning')->assertStatus(401);
        $card()->assertSee('with the id "dryfo-learning"');

        $this->send($payload)->assertOk();
        $card()->assertDontSee('minutes apart')->assertDontSee('the secret does not match');
    }

    public function test_the_card_shows_where_the_app_is_as_its_links_say(): void
    {
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $this->send(['mode' => 'replace', 'alerts' => [$this->alert(over: ['url' => 'https://training.company.example:8443/start?x=1'])]])->assertOk()->assertJsonMissingPath('address');
        $this->send(['mode' => 'merge', 'alerts' => []])->assertOk();

        Livewire::actingAs($admin)->test(ConnectedApps::class)->assertSee('https://training.company.example:8443')->assertDontSee('/start?x=1');
    }

    public function test_rotating_the_secret_stops_the_old_one(): void
    {
        $this->app_();
        $old = $this->secret;
        $page = Livewire::actingAs($this->makeUser(['admin']))->test(ConnectedApps::class)->call('rotate', $this->app_()->id);

        $this->send(['mode' => 'merge', 'alerts' => []], secret: $old)->assertStatus(401);
        $this->send(['mode' => 'merge', 'alerts' => []], secret: $page->get('secret'))->assertOk();
    }

    public function test_switching_off_and_removing(): void
    {
        $nina = $this->person();
        $this->replace($this->alert());
        $page = Livewire::actingAs($this->makeUser(['admin']))->test(ConnectedApps::class)->call('toggle', $this->app_()->id);
        $this->assertSame([], app(Alerts::class)->openFor($nina)->all(), 'a switched-off app shows nothing');

        $page->call('remove', $this->app_()->id);
        $this->assertSame(0, ConnectedApp::count());
        $this->assertSame(0, AppAlert::count());
        $this->assertSame(0, $nina->notifications()->count());
    }

    public function test_names_and_ids_are_checked_and_only_administrators_get_there(): void
    {
        $page = Livewire::actingAs($this->makeUser(['admin']))->test(ConnectedApps::class)->call('add')->assertHasErrors('name');
        $this->app_();
        $page->set('name', 'Again')->set('key', 'training')->call('add')->assertHasErrors('key');

        Livewire::actingAs($this->makeUser(['employee']))->test(ConnectedApps::class)->assertForbidden();
    }

    public function test_the_settings_page_has_the_card(): void
    {
        $this->actingAs($this->makeUser(['admin'], ['locale' => 'en']))->get('/admin/settings')->assertOk()->assertSee('Connected apps');
    }

    // ── Privacy ───────────────────────────────────────────────────────────────────────

    public function test_it_is_in_the_download_of_my_data_and_leaves_with_the_person(): void
    {
        $nina = $this->person();
        $this->replace($this->alert());

        $data = app(PersonalData::class)->for($nina);
        $this->assertSame('Training', $data['notices_from_other_apps'][0]['from']);

        $nina->update(['is_active' => false]);
        app(Anonymiser::class)->anonymise($nina->fresh());
        $this->assertSame(0, AppAlert::count());
    }

    public function test_the_privacy_notice_lists_it(): void
    {
        $this->actingAs($this->person())->get('/privacy')->assertOk()->assertSee('Notices from other apps')->assertSee('No history');
    }
}
