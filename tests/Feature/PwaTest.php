<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\Reminder;
use App\Models\User;
use App\Notifications\ReminderDue;
use App\Services\Push\Push;
use App\Services\Push\PushTransport;
use App\Services\Push\Vapid;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** The Hub as an installable app: manifest, icons, offline page, service worker, and notifications pushed to devices. */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    private FakePushTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->transport = new FakePushTransport;
        $this->app->instance(PushTransport::class, $this->transport);
        $this->app->forgetInstance(Push::class);
    }

    private function person(): User
    {
        return $this->makeUser(['employee'], ['locale' => 'en']);
    }

    private function subscription(array $overrides = []): array
    {
        return $overrides + ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'BPublicKeyOfTheBrowser', 'auth' => 'authsecret']];
    }

    public function test_manifest_describes_an_installable_app(): void
    {
        $response = $this->get('/manifest.webmanifest')->assertOk();
        $this->assertStringContainsString('application/manifest+json', $response->headers->get('Content-Type'));
        $m = $response->json();

        $this->assertSame('standalone', $m['display']);
        $this->assertSame('/?source=pwa', $m['start_url']);
        $this->assertLessThanOrEqual(12, mb_strlen($m['short_name']));
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $m['theme_color']);
        $purposes = collect($m['icons'])->pluck('purpose')->all();
        $this->assertContains('any', $purposes);
        $this->assertContains('maskable', $purposes);
        $this->assertContains('512x512', collect($m['icons'])->pluck('sizes')->all());
        foreach ($m['icons'] as $icon) {
            $this->get($icon['src'])->assertOk();
        }
    }

    public function test_icons_are_real_pngs_of_the_right_size(): void
    {
        foreach (['icon-192' => 192, 'icon-512' => 512, 'icon-maskable-512' => 512, 'apple-touch-icon-180' => 180, 'badge-96' => 96] as $name => $size) {
            $response = $this->get("/pwa/$name.png")->assertOk();
            $this->assertSame('image/png', $response->headers->get('Content-Type'));
            $info = getimagesizefromstring($response->baseResponse->getFile()->getContent());
            $this->assertSame([$size, $size], [$info[0], $info[1]], $name);
        }
        $this->get('/pwa/icon-777.png')->assertNotFound();
        $this->get('/pwa/evil-192.png')->assertNotFound();
    }

    public function test_offline_page_and_service_worker_are_served(): void
    {
        $this->get('/offline')->assertOk()->assertSee(__('ui.offline.title', [], 'el'));
        $this->assertFileExists(public_path('sw.js'));
        $this->assertStringContainsString("addEventListener('push'", file_get_contents(public_path('sw.js')));
    }

    public function test_pages_link_the_manifest_and_signed_in_people_get_the_push_key(): void
    {
        $this->get('/login')->assertOk()->assertSee('rel="manifest"', false)->assertDontSee('hub-push', false);

        $this->actingAs($this->person())->get('/')->assertOk()->assertSee('name="hub-push"', false)->assertSee('apple-touch-icon', false);
    }

    public function test_a_device_subscribes_and_unsubscribes_for_its_owner_only(): void
    {
        $me = $this->person();
        $other = $this->person();

        $this->postJson('/push/subscribe', $this->subscription())->assertUnauthorized();

        $this->actingAs($me)->postJson('/push/subscribe', $this->subscription())->assertOk()->assertJson(['subscribed' => true]);
        $this->assertSame(1, PushSubscription::where('user_id', $me->id)->count());

        // the same device again is the same row, not a second one
        $this->actingAs($me)->postJson('/push/subscribe', $this->subscription())->assertOk();
        $this->assertSame(1, PushSubscription::count());

        // someone else cannot remove it
        $this->actingAs($other)->postJson('/push/unsubscribe', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(1, PushSubscription::count());

        $this->actingAs($me)->postJson('/push/unsubscribe', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_the_same_device_signing_in_as_someone_else_moves_to_them(): void
    {
        $me = $this->person();
        $other = $this->person();
        $this->actingAs($me)->postJson('/push/subscribe', $this->subscription())->assertOk();
        $this->actingAs($other)->postJson('/push/subscribe', $this->subscription())->assertOk();

        $this->assertSame(1, PushSubscription::count());
        $this->assertSame($other->id, PushSubscription::first()->user_id);
    }

    public function test_only_the_browsers_own_push_services_are_accepted(): void
    {
        $me = $this->person();
        foreach ([
            'http://fcm.googleapis.com/fcm/send/x',          // not https
            'https://169.254.169.254/latest/meta-data',       // internal address
            'https://localhost/push',
            'https://fcm.googleapis.com.evil.example/x',      // look-alike
            'https://evilgoogleapis.com/x',
            'https://user@fcm.googleapis.com/x',              // credentials in the URL
            'https://fcm.googleapis.com:8443/x',              // odd port
            'ftp://fcm.googleapis.com/x',
        ] as $endpoint) {
            $this->actingAs($me)->postJson('/push/subscribe', $this->subscription(['endpoint' => $endpoint]))->assertStatus(422);
        }
        $this->assertSame(0, PushSubscription::count());

        foreach (['https://fcm.googleapis.com/fcm/send/x', 'https://updates.push.services.mozilla.com/wpush/v2/x', 'https://web.push.apple.com/x', 'https://wns2-par02p.notify.windows.com/x'] as $endpoint) {
            $this->actingAs($me)->postJson('/push/subscribe', $this->subscription(['endpoint' => $endpoint]))->assertOk();
        }
    }

    public function test_subscribing_needs_the_keys(): void
    {
        $me = $this->person();
        $this->actingAs($me)->postJson('/push/subscribe', ['endpoint' => self::ENDPOINT])->assertStatus(422);
        $this->actingAs($me)->postJson('/push/subscribe', $this->subscription(['contentEncoding' => 'rot13']))->assertStatus(422);
    }

    public function test_a_person_keeps_at_most_ten_devices(): void
    {
        $me = $this->person();
        foreach (range(1, 12) as $i) {
            $this->actingAs($me)->postJson('/push/subscribe', $this->subscription(['endpoint' => "https://fcm.googleapis.com/fcm/send/device-$i"]))->assertOk();
        }
        $this->assertSame(Push::MAX_PER_USER, PushSubscription::where('user_id', $me->id)->count());
    }

    public function test_push_is_off_when_the_hub_is_not_secure_or_it_is_switched_off(): void
    {
        $me = $this->person();
        config(['portal.push.enabled' => false]);
        $this->actingAs($me)->postJson('/push/subscribe', $this->subscription())->assertNotFound();
        $this->actingAs($me)->get('/')->assertDontSee('name="hub-push"', false);

        config(['portal.push.enabled' => true, 'app.url' => 'http://hub.company.test']);
        $this->actingAs($me)->postJson('/push/subscribe', $this->subscription())->assertNotFound();
        $this->assertFalse(app(Push::class)->available());

        config(['app.url' => 'https://hub.company.test']);
        $this->assertTrue(app(Push::class)->available());
    }

    public function test_send_reaches_every_device_of_the_person_and_forgets_dead_ones(): void
    {
        $me = $this->person();
        $other = $this->person();
        $push = app(Push::class);
        $push->subscribe($me, 'https://fcm.googleapis.com/fcm/send/a', 'k1', 'a1');
        $gone = $push->subscribe($me, 'https://fcm.googleapis.com/fcm/send/gone', 'k2', 'a2');
        $push->subscribe($other, 'https://fcm.googleapis.com/fcm/send/b', 'k3', 'a3');
        $this->transport->outcomes = [$gone->id => 'gone'];

        $reached = $push->send($me, ['title' => 'Stand-up', 'body' => 'in 5 minutes', 'url' => '/planner/reminders', 'tag' => 'r-1']);

        $this->assertSame(1, $reached);
        $this->assertCount(1, $this->transport->deliveries);
        $this->assertCount(2, $this->transport->deliveries[0]['to']);
        $payload = json_decode($this->transport->deliveries[0]['payload'], true);
        $this->assertSame(['Stand-up', 'in 5 minutes', '/planner/reminders'], [$payload['title'], $payload['body'], $payload['url']]);
        $this->assertSame(1, PushSubscription::where('user_id', $me->id)->count(), 'the expired device was forgotten');
        $this->assertSame(1, PushSubscription::where('user_id', $other->id)->count(), 'nobody else was touched');
        $this->assertNotNull(PushSubscription::where('user_id', $me->id)->first()->last_used_at);
    }

    public function test_a_notification_may_only_open_pages_of_this_hub(): void
    {
        $me = $this->person();
        app(Push::class)->subscribe($me, 'https://fcm.googleapis.com/fcm/send/a', 'k', 'a');
        $push = app(Push::class);

        foreach (['https://evil.example/phish' => '/', 'javascript:alert(1)' => '/', 'planner/todos' => '/', '/planner/todos?x=1' => '/planner/todos?x=1'] as $given => $expected) {
            $this->transport->deliveries = [];
            $push->send($me, ['title' => 't', 'url' => $given]);
            $this->assertSame($expected, json_decode($this->transport->deliveries[0]['payload'], true)['url'], $given);
        }
    }

    public function test_a_failing_push_service_never_breaks_the_caller(): void
    {
        $me = $this->person();
        app(Push::class)->subscribe($me, 'https://fcm.googleapis.com/fcm/send/a', 'k', 'a');
        $this->transport->throw = true;

        $this->assertSame(0, app(Push::class)->send($me, ['title' => 'x']));
        $this->assertSame(1, PushSubscription::count());
    }

    public function test_a_reminder_in_the_bell_is_pushed_exactly_once(): void
    {
        $me = $this->person();
        app(Push::class)->subscribe($me, 'https://fcm.googleapis.com/fcm/send/a', 'k', 'a');
        $reminder = Reminder::create(['user_id' => $me->id, 'title' => 'Renew the contract', 'notes' => null, 'remind_at' => now()->subMinute(), 'send_email' => false]);

        $me->notify(new ReminderDue($reminder));

        $this->assertSame(1, $me->notifications()->count());
        $this->assertCount(1, $this->transport->deliveries, 'one bell entry, one push');
        $this->assertSame('Renew the contract', json_decode($this->transport->deliveries[0]['payload'], true)['title']);
    }

    public function test_test_push_goes_to_the_callers_devices(): void
    {
        $me = $this->person();
        app(Push::class)->subscribe($me, 'https://fcm.googleapis.com/fcm/send/a', 'k', 'a');

        $this->actingAs($me)->postJson('/push/test')->assertOk()->assertJson(['sent' => 1]);
        $this->assertSame('It works!', json_decode($this->transport->deliveries[0]['payload'], true)['title']);
    }

    public function test_the_hub_makes_its_own_keys_once_and_keeps_the_private_half_encrypted(): void
    {
        $first = app(Vapid::class)->publicKey();
        $this->assertNotSame('', $first);
        app(Settings::class)->flush();
        $this->assertSame($first, app(Vapid::class)->publicKey(), 'the same key every time');

        $stored = (array) setting('push.vapid');
        $this->assertNotSame($stored['private'], app(Vapid::class)->keys()['privateKey']);
    }
}

class FakePushTransport implements PushTransport
{
    /** @var array<int, array{to: array<int, int>, payload: string}> */
    public array $deliveries = [];

    /** @var array<int, string> subscription id => 'gone' | 'failed' */
    public array $outcomes = [];

    public bool $throw = false;

    public function deliver(iterable $subs, string $payload): array
    {
        if ($this->throw) {
            throw new \RuntimeException('push service down');
        }
        $subs = $subs instanceof Collection ? $subs : collect($subs);
        $this->deliveries[] = ['to' => $subs->pluck('id')->all(), 'payload' => $payload];

        return $subs->mapWithKeys(fn ($s) => [$s->id => $this->outcomes[$s->id] ?? 'ok'])->all();
    }
}
