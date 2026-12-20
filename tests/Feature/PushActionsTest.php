<?php

namespace Tests\Feature;

use App\Models\Reminder;
use App\Models\User;
use App\Notifications\ReminderDue;
use App\Services\Push\Push;
use App\Services\Push\PushTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** "Snooze" and "Done" on a reminder's notification: signed, single-use links that need no session. */
class PushActionsTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $sent = &$this->sent;
        $this->app->instance(PushTransport::class, new class($sent) implements PushTransport
        {
            public function __construct(public array &$sent) {}

            public function deliver(iterable $subs, string $payload): array
            {
                $this->sent[] = json_decode($payload, true);

                return collect($subs)->mapWithKeys(fn ($s) => [$s->id => 'ok'])->all();
            }
        });
        $this->app->forgetInstance(Push::class);
    }

    private function person(string $locale = 'en'): User
    {
        $user = $this->makeUser(['employee'], ['locale' => $locale]);
        app(Push::class)->subscribe($user, 'https://fcm.googleapis.com/fcm/send/dev-'.$user->id, 'k', 'a');

        return $user;
    }

    private function due(User $user, array $over = []): Reminder
    {
        return Reminder::create($over + ['user_id' => $user->id, 'title' => 'Call Maria', 'remind_at' => now()->subMinute(), 'send_email' => false]);
    }

    /** The two links of the push the person got. @return array<string, string> */
    private function links(User $user, Reminder $reminder): array
    {
        $this->sent = [];
        $user->notify(new ReminderDue($reminder));

        return collect($this->sent[0]['actions'] ?? [])->pluck('url', 'action')->all();
    }

    public function test_a_reminders_push_carries_two_buttons_with_signed_relative_links_in_the_persons_language(): void
    {
        $user = $this->person();
        $this->due($user);
        $reminder = Reminder::first();
        $this->sent = [];
        $user->notify(new ReminderDue($reminder));

        $actions = $this->sent[0]['actions'];
        $this->assertSame(['snooze', 'done'], array_column($actions, 'action'));
        $this->assertSame(['Snooze 1 h', 'Done'], array_column($actions, 'title'));
        foreach ($actions as $a) {
            $this->assertStringStartsWith('/push/act?', $a['url'], 'a path on this Hub, not a host');
            $this->assertStringContainsString('signature=', $a['url']);
        }
        $greek = $this->person('el');
        $this->sent = [];
        $greek->notify(new ReminderDue($this->due($greek)));
        $this->assertSame(['Αναβολή 1 ώρα', 'Έγινε'], array_column($this->sent[0]['actions'], 'title'));
    }

    public function test_a_repeating_reminder_and_other_notifications_have_no_buttons(): void
    {
        $user = $this->person();
        $this->sent = [];
        $user->notify(new ReminderDue($this->due($user, ['repeat' => 'daily'])));
        $this->assertSame([], $this->sent[0]['actions']);
    }

    public function test_snooze_moves_the_reminder_an_hour_on_without_a_session_and_works_once(): void
    {
        $user = $this->person();
        $reminder = $this->due($user);
        $links = $this->links($user, $reminder);

        $this->postJson($links['snooze'])->assertOk()->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Snoozed until '));
        $this->assertEqualsWithDelta(now()->addHour()->timestamp, $reminder->fresh()->remind_at->timestamp, 5);

        $before = $reminder->fresh()->remind_at;
        $this->travel(10)->minutes();
        $this->postJson($links['snooze'])->assertOk()->assertJsonPath('message', 'Already done.');
        $this->assertTrue($before->equalTo($reminder->fresh()->remind_at), 'a second press changes nothing');
    }

    public function test_done_removes_the_reminder(): void
    {
        $user = $this->person();
        $reminder = $this->due($user);
        $links = $this->links($user, $reminder);

        $this->postJson($links['done'])->assertOk()->assertJsonPath('message', 'Done. The reminder is removed.');
        $this->assertNull(Reminder::find($reminder->id));
    }

    public function test_the_link_cannot_be_changed_or_used_for_anything_else(): void
    {
        $user = $this->person();
        $mine = $this->due($user);
        $other = $this->person();
        $theirs = $this->due($other, ['title' => 'Not mine']);
        $links = $this->links($user, $mine);

        // another reminder, another person or another action: the signature no longer fits
        $this->postJson(str_replace("r={$mine->id}", "r={$theirs->id}", $links['snooze']))->assertForbidden();
        $this->postJson(str_replace("u={$user->id}", "u={$other->id}", $links['snooze']))->assertForbidden();
        $this->postJson(str_replace('do=snooze', 'do=done', $links['snooze']))->assertForbidden();
        $this->postJson('/push/act?u='.$user->id.'&r='.$mine->id.'&do=done&n=abc')->assertForbidden();
        $this->postJson('/push/act')->assertForbidden();
        $this->assertNotNull($theirs->fresh());
        $this->assertNotNull($mine->fresh());
    }

    public function test_the_link_expires_and_dead_people_or_reminders_get_nothing(): void
    {
        $user = $this->person();
        $reminder = $this->due($user);
        $links = $this->links($user, $reminder);

        $this->travel(37)->hours();
        $this->postJson($links['done'])->assertForbidden();
        $this->travelBack();

        $links = $this->links($user, $reminder);
        $reminder->delete();
        $this->postJson($links['done'])->assertNotFound();

        $again = $this->due($user);
        $links = $this->links($user, $again);
        $user->update(['is_active' => false]);
        $this->postJson($links['snooze'])->assertNotFound();
    }

    public function test_a_future_reminder_cannot_be_snoozed_and_it_works_without_csrf(): void
    {
        $user = $this->person();
        $reminder = $this->due($user, ['remind_at' => now()->addDay()]);
        $url = URL::temporarySignedRoute('push.act', now()->addHour(), ['u' => $user->id, 'r' => $reminder->id, 'do' => 'snooze', 'n' => 'xyz'], absolute: false);

        // a real browser request: no CSRF token, no cookies
        $this->post($url, [], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_the_service_worker_shows_the_buttons_and_only_calls_this_hub(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString('actions:', $sw);
        $this->assertStringContainsString('event.action', $sw);
        $this->assertStringContainsString('link.origin !== self.location.origin', $sw);
        $this->assertStringContainsString("credentials: 'omit'", $sw);
    }

    public function test_buttons_are_cleaned_before_they_leave_the_server(): void
    {
        $user = $this->person();
        app(Push::class)->send($user, ['title' => 'x', 'actions' => [
            ['action' => 'snooze', 'title' => str_repeat('A', 80), 'url' => '/push/act?x=1'],
            ['action' => 'evil', 'title' => 'Other site', 'url' => 'https://evil.example/steal'],
            ['action' => 'proto', 'title' => 'Relative', 'url' => '//evil.example'],
            ['action' => 'Bad Name', 'title' => 'x', 'url' => '/ok'],
            ['action' => 'third', 'title' => 'third', 'url' => '/ok'],
        ]]);

        $actions = $this->sent[0]['actions'];
        $this->assertCount(1, $actions);
        $this->assertSame(30, mb_strlen($actions[0]['title']));
    }
}
