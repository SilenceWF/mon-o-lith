<?php

namespace Tests\Feature;

use App\Livewire\NotificationSettings;
use App\Mail\Rooms\BookingNotice;
use App\Models\Announcement;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\AnnouncementPosted;
use App\Notifications\Channels\PushChannel;
use App\Notifications\HubNotification;
use App\Notifications\VisitorArrived;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Services\Notifications\Kinds;
use App\Services\Notifications\Preferences;
use App\Services\Push\Push;
use App\Services\Push\PushTransport;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Notifier;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.1.7: each person chooses, per kind of notice, the bell, their phone and email; quiet hours and a pause hold back the phone only. */
class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    private NotifyFakeTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
        $this->transport = new NotifyFakeTransport;
        $this->app->instance(PushTransport::class, $this->transport);
        $this->app->forgetInstance(Push::class);
        app()->setLocale('en');
    }

    private function me(array $roles = ['employee']): User
    {
        return $this->makeUser($roles, ['locale' => 'en']);
    }

    private function withDevice(User $user): User
    {
        app(Push::class)->subscribe($user, 'https://fcm.googleapis.com/fcm/send/'.$user->id, 'k', 'a');

        return $user;
    }

    private function prefs(): Preferences
    {
        return app(Preferences::class);
    }

    private function arrival(User $host): Visitor
    {
        return app(Visitors::class)->register($host, ['name' => 'Vera Visitor', 'expected_on' => '2026-12-14']);
    }

    // ── Starting points and choices ───────────────────────────────────────────────────

    public function test_everything_starts_in_the_bell_and_most_things_on_the_phone(): void
    {
        $me = $this->me();

        $this->assertSame(['database', 'push'], $this->prefs()->channels($me, 'visitor_arrived'));
        $this->assertSame(['database'], $this->prefs()->channels($me, 'board_comment'), 'comments are the noisy ones: not on the phone until asked');
        $this->assertFalse($this->prefs()->wants($me, 'visitor_arrived', 'mail'), 'a kind without an email has none');
        $this->assertTrue($this->prefs()->wants($me, 'booking_update', 'mail'));
    }

    public function test_a_person_can_switch_each_way_of_hearing_about_each_kind(): void
    {
        $me = $this->me();
        $this->prefs()->set($me, 'visitor_arrived', 'push', false);
        $this->prefs()->set($me, 'board_comment', 'push', true);
        $this->prefs()->set($me, 'announcement', 'bell', false);

        $this->assertSame(['database'], $this->prefs()->channels($me, 'visitor_arrived'));
        $this->assertSame(['database', 'push'], $this->prefs()->channels($me, 'board_comment'));
        $this->assertSame(['push'], $this->prefs()->channels($me, 'announcement'));

        $this->prefs()->set($me, 'announcement', 'push', false);
        $this->assertSame([], $this->prefs()->channels($me, 'announcement'), 'silence is allowed for what is optional');
        $this->assertSame(0, $this->silenceTest($me), 'and nothing is stored in the bell');
    }

    private function silenceTest(User $me): int
    {
        $before = $me->notifications()->count();
        $me->notify(new AnnouncementPosted(Announcement::create(['title' => ['en' => 'Office closed'], 'level' => 'info', 'audience' => 'all', 'dismissible' => true])));

        return $me->notifications()->count() - $before;
    }

    public function test_what_matters_always_reaches_the_bell_and_cannot_be_switched_off(): void
    {
        $me = $this->me();
        foreach (['reminder', 'booking_released', 'asset_overdue', 'asset_deadline'] as $kind) {
            $this->prefs()->set($me, $kind, 'bell', false);
            $this->prefs()->set($me, $kind, 'push', false);

            $this->assertTrue($this->prefs()->wants($me->fresh(), $kind, 'bell'), $kind);
            $this->assertSame(['database'], $this->prefs()->channels($me->fresh(), $kind), $kind);
        }
    }

    public function test_only_differences_from_the_starting_point_are_kept(): void
    {
        $me = $this->me();
        $this->prefs()->set($me, 'board_comment', 'push', true);
        $this->assertSame(['board_comment' => ['push' => true]], $me->fresh()->pref('notify.kinds'));

        $this->prefs()->set($me, 'board_comment', 'push', false); // back to where it starts
        $this->assertNull($me->fresh()->preferences, 'nothing is left behind');
    }

    public function test_a_choice_for_something_that_does_not_exist_is_ignored(): void
    {
        $me = $this->me();
        $this->prefs()->set($me, 'made_up', 'push', true);
        $this->prefs()->set($me, 'visitor_arrived', 'mail', true); // no email for this kind
        $this->prefs()->set($me, 'visitor_arrived', 'smoke', true);

        $this->assertNull($me->fresh()->preferences);
    }

    public function test_the_company_decides_where_people_start_and_they_can_still_change_it(): void
    {
        app(Settings::class)->set('notifications', ['defaults' => ['board_comment' => ['push' => true], 'booking_update' => ['mail' => false]]]);
        $me = $this->me();

        $this->assertTrue($this->prefs()->wants($me, 'board_comment', 'push'));
        $this->assertFalse($this->prefs()->wants($me, 'booking_update', 'mail'));

        $this->prefs()->set($me, 'board_comment', 'push', false);
        $this->assertFalse($this->prefs()->wants($me->fresh(), 'board_comment', 'push'));
        $this->assertSame(['board_comment' => ['push' => false]], $me->fresh()->pref('notify.kinds'), 'a difference from the company start is kept');
    }

    // ── The phone: really sent, or not ────────────────────────────────────────────────

    public function test_a_notice_reaches_the_bell_and_the_device_and_the_choice_is_respected(): void
    {
        $host = $this->withDevice($this->me());
        $this->arrival($host);
        $visitor = Visitor::firstOrFail();
        $host->notify(new VisitorArrived($visitor));

        $this->assertSame(1, $host->notifications()->count());
        $this->assertCount(1, $this->transport->deliveries);
        $this->assertSame('Vera Visitor has arrived', json_decode($this->transport->deliveries[0]['payload'], true)['title']);

        $this->prefs()->set($host, 'visitor_arrived', 'push', false);
        $host->fresh()->notify(new VisitorArrived($visitor));
        $this->assertSame(2, $host->notifications()->count(), 'still in the bell');
        $this->assertCount(1, $this->transport->deliveries, 'but not on the phone');

        $this->prefs()->set($host, 'visitor_arrived', 'push', true);
        $this->prefs()->set($host, 'visitor_arrived', 'bell', false);
        $host->fresh()->notify(new VisitorArrived($visitor));
        $this->assertSame(2, $host->notifications()->count(), 'not in the bell');
        $this->assertCount(2, $this->transport->deliveries, 'only on the phone');
    }

    public function test_the_push_channel_ignores_somebody_without_a_title(): void
    {
        $me = $this->withDevice($this->me());
        $notification = new class extends HubNotification
        {
            public const KIND = 'announcement';

            public function toArray(object $notifiable): array
            {
                return ['kind' => 'announcement', 'title' => ''];
            }
        };

        app(PushChannel::class)->send($me, $notification);
        $this->assertSame([], $this->transport->deliveries);
    }

    // ── Quiet hours and pause ─────────────────────────────────────────────────────────

    public function test_quiet_hours_hold_back_the_phone_but_never_the_bell(): void
    {
        $host = $this->withDevice($this->me());
        $visitor = $this->arrival($host);
        $this->prefs()->setQuiet($host, '08:00', '10:00'); // it is 09:00

        $this->assertFalse($this->prefs()->mayPushNow($host->fresh()));
        $host->fresh()->notify(new VisitorArrived($visitor));
        $this->assertSame(1, $host->notifications()->count());
        $this->assertSame([], $this->transport->deliveries);

        // not even when the person turned the bell off for it: quiet hours delay nothing
        $this->prefs()->set($host, 'visitor_arrived', 'bell', false);
        $host->fresh()->notify(new VisitorArrived($visitor));
        $this->assertSame(2, $host->notifications()->count());
    }

    public function test_quiet_hours_can_run_over_midnight(): void
    {
        $me = $this->me();
        $this->prefs()->setQuiet($me, '22:00', '07:00');

        $this->assertTrue($this->prefs()->mayPushNow($me->fresh()), '09:00 is outside');
        $this->travelTo(Carbon::parse('2026-12-14 21:00:00', 'UTC')); // 23:00 in Athens
        $this->assertFalse($this->prefs()->mayPushNow($me->fresh()));
        $this->travelTo(Carbon::parse('2026-12-15 03:00:00', 'UTC')); // 05:00
        $this->assertFalse($this->prefs()->mayPushNow($me->fresh()));
        $this->travelTo(Carbon::parse('2026-12-15 05:30:00', 'UTC')); // 07:30
        $this->assertTrue($this->prefs()->mayPushNow($me->fresh()));
    }

    public function test_quiet_hours_need_two_different_valid_times(): void
    {
        $me = $this->me();
        foreach ([['25:00', '07:00'], ['22:00', '22:00'], ['22:00', null], ['ten', 'eleven']] as [$from, $to]) {
            $this->prefs()->setQuiet($me, $from, $to);
            $this->assertNull($this->prefs()->quiet($me->fresh()), json_encode([$from, $to]));
        }
    }

    public function test_pausing_the_phone_for_a_while_then_resuming(): void
    {
        $host = $this->withDevice($this->me());
        $visitor = $this->arrival($host);

        $this->prefs()->pause($host, '1h');
        $this->assertNotNull($this->prefs()->pausedUntil($host->fresh()));
        $host->fresh()->notify(new VisitorArrived($visitor));
        $this->assertSame([], $this->transport->deliveries);

        $this->travelTo(now()->addMinutes(61));
        $this->assertTrue($this->prefs()->mayPushNow($host->fresh()), 'the hour is over');

        $this->prefs()->pause($host, '4h');
        $this->prefs()->pause($host, null); // resume
        $this->assertNull($this->prefs()->pausedUntil($host->fresh()));
        $this->assertNull($host->fresh()->preferences);
    }

    public function test_until_morning_means_the_next_seven_oclock(): void
    {
        $me = $this->me();
        $this->prefs()->pause($me, 'morning'); // it is Monday 09:00: tomorrow

        $this->assertSame('2026-12-15 07:00', Zone::local($this->prefs()->pausedUntil($me->fresh()))->format('Y-m-d H:i'));
    }

    // ── Room bookings ─────────────────────────────────────────────────────────────────

    private function mailOn(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hub@example.test']);
        app(Settings::class)->set('mail', ['sending_enabled' => true]);
        Mail::fake();
    }

    public function test_a_decision_on_a_booking_reaches_the_owner_in_the_bell_and_by_email_as_they_chose(): void
    {
        $this->mailOn();
        $owner = $this->makeUser(['employee'], ['locale' => 'en', 'email' => 'owen@example.test']);
        $booking = app(Bookings::class)->create($owner, $this->input())->first();
        $this->assertSame(0, $owner->notifications()->count(), 'what they just did themselves is not announced to them in the bell');
        Mail::assertSent(BookingNotice::class, fn ($m) => $m->kind === 'confirmed' && $m->hasTo('owen@example.test'));

        app(Notifier::class)->booking('approved', $booking->fresh(['room', 'owner', 'type']), 'Go ahead');
        $note = $owner->notifications()->firstOrFail();
        $this->assertSame('booking_update', $note->data['kind']);
        $this->assertStringContainsString('Booking approved', $note->data['title']);
        $this->assertStringContainsString('Go ahead', $note->data['body']);
        Mail::assertSent(BookingNotice::class, fn ($m) => $m->kind === 'approved');

        $this->prefs()->set($owner, 'booking_update', 'mail', false);
        app(Notifier::class)->booking('rejected', $booking->fresh(['room', 'owner', 'type']));
        $this->assertSame(2, $owner->notifications()->count(), 'the bell tells them even without the email');
        Mail::assertNotSent(BookingNotice::class, fn ($m) => $m->kind === 'rejected');
    }

    public function test_cancelling_your_own_booking_tells_you_nothing_and_a_released_room_only_once(): void
    {
        $owner = $this->me();
        $booking = app(Bookings::class)->create($owner, $this->input())->first();

        app(Notifier::class)->booking('cancelled', $booking->fresh(['room', 'owner', 'type']), null, $owner);
        $this->assertSame(0, $owner->notifications()->count());

        $booking->forceFill(['released_at' => now()])->save();
        app(Notifier::class)->booking('cancelled', $booking->fresh(['room', 'owner', 'type']));
        $this->assertSame(0, $owner->notifications()->count(), 'the "room given away" notice already says it');
    }

    // ── The page ──────────────────────────────────────────────────────────────────────

    public function test_the_page_lists_what_applies_to_the_person_and_saves_their_choices(): void
    {
        $me = $this->me();
        $page = Livewire::actingAs($me)->test(NotificationSettings::class)
            ->assertSee('Notifications')->assertSee('My reminders')->assertSee('A visitor has arrived')->assertSee('Announcements');

        $page->call('toggle', 'board_comment', 'push');
        $this->assertTrue($this->prefs()->wants($me->fresh(), 'board_comment', 'push'));
        $page->call('toggle', 'board_comment', 'push');
        $this->assertFalse($this->prefs()->wants($me->fresh(), 'board_comment', 'push'));
        $this->assertNull($me->fresh()->preferences);
    }

    public function test_the_page_will_not_change_what_cannot_be_changed(): void
    {
        $me = $this->me();
        $page = Livewire::actingAs($me)->test(NotificationSettings::class);

        $page->call('toggle', 'reminder', 'bell')->call('toggle', 'made_up', 'push')->call('toggle', 'visitor_arrived', 'mail')->call('toggle', 'announcement', 'smoke');
        $this->assertNull($me->fresh()->preferences);
    }

    public function test_somebody_sees_only_the_kinds_they_could_ever_get(): void
    {
        $nobody = $this->makeUser([], ['locale' => 'en']);

        $this->assertSame(['company' => ['app_alert', 'announcement']], Kinds::for($nobody));
        Livewire::actingAs($nobody)->test(NotificationSettings::class)->assertSee('Announcements')->assertDontSee('A visitor has arrived')->assertDontSee('My reminders');
        $this->assertCount(count(Kinds::all()), collect(Kinds::for($this->makeUser(['admin'])))->flatten(), 'an administrator holds every permission');
    }

    public function test_quiet_hours_and_pause_are_set_on_the_page(): void
    {
        $me = $this->me();
        $page = Livewire::actingAs($me)->test(NotificationSettings::class)
            ->set('quietOn', true)->set('quietFrom', '21:30')->set('quietTo', '07:15')->assertHasNoErrors();
        $this->assertSame(['from' => '21:30', 'to' => '07:15'], $this->prefs()->quiet($me->fresh()));

        $page->set('quietTo', '21:30')->assertHasErrors('quietTo'); // the same time twice
        $this->assertSame(['from' => '21:30', 'to' => '07:15'], $this->prefs()->quiet($me->fresh()), 'the bad value was not saved');

        $page->set('quietTo', '07:15')->set('quietOn', false);
        $this->assertNull($this->prefs()->quiet($me->fresh()));

        $page->call('pause', '1h')->assertSee('Paused until')->call('pause')->assertDontSee('Paused until')->call('pause', 'forever');
        $this->assertNull($this->prefs()->pausedUntil($me->fresh()), 'an unknown length is not a pause');
    }

    public function test_everything_can_go_back_to_the_starting_point(): void
    {
        $me = $this->me();
        $this->prefs()->set($me, 'board_comment', 'push', true);
        $this->prefs()->setQuiet($me, '22:00', '07:00');
        $this->prefs()->pause($me, '4h');
        $me->setPref('theme_hint', 'keep-me'); // other personal choices stay

        Livewire::actingAs($me->fresh())->test(NotificationSettings::class)->call('resetAll')->assertSet('quietOn', false);

        $this->assertSame(['theme_hint' => 'keep-me'], $me->fresh()->preferences);
    }

    public function test_the_page_needs_signing_in_and_is_linked_from_the_bell(): void
    {
        $this->get('/notifications/settings')->assertRedirect('/login');
        $this->actingAs($this->me())->get('/notifications/settings')->assertOk()->assertSee('Quiet hours every day');
    }

    // ── Packs ─────────────────────────────────────────────────────────────────────────

    /** @return string[] */
    private function packProblems(string $notifications): array
    {
        $dir = sys_get_temp_dir().'/pack-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($dir);
        file_put_contents("$dir/pack.yaml", "slug: t\ncompany: { name: T }\nlocales: [en]\n$notifications");
        try {
            app(PackLoader::class)->read($dir);
        } catch (PackException $e) {
            return $e->errors;
        }

        return [];
    }

    public function test_a_pack_may_set_where_people_start(): void
    {
        $this->assertSame([], $this->packProblems("notifications:\n  defaults:\n    board_comment: { push: true }\n    booking_update: { mail: false, bell: true }\n"));
    }

    public function test_a_pack_with_wrong_notification_defaults_says_what_is_wrong(): void
    {
        $problems = implode("\n", $this->packProblems("notifications:\n  defaults:\n    made_up: { push: true }\n    visitor_arrived: { mail: true }\n    board_comment: { push: yes please }\n    reminder: { bell: false }\n  other: 1\n"));

        $this->assertStringContainsString('made_up is not a kind', $problems);
        $this->assertStringContainsString("'visitor_arrived' cannot be sent by 'mail'", $problems);
        $this->assertStringContainsString('board_comment.push must be true or false', $problems);
        $this->assertStringContainsString('reminder.bell cannot be false', $problems);
        $this->assertStringContainsString('notifications.other is not known', $problems);
    }
}

class NotifyFakeTransport implements PushTransport
{
    /** @var array<int, array{to: array<int, int>, payload: string}> */
    public array $deliveries = [];

    public function deliver(iterable $subs, string $payload): array
    {
        $subs = $subs instanceof Collection ? $subs : collect($subs);
        $this->deliveries[] = ['to' => $subs->pluck('id')->all(), 'payload' => $payload];

        return $subs->mapWithKeys(fn ($s) => [$s->id => 'ok'])->all();
    }
}
