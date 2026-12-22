<?php

namespace Tests\Feature;

use App\Livewire\NotificationSettings;
use App\Mail\DigestMail;
use App\Models\User;
use App\Notifications\VisitorArrived;
use App\Services\Alerts\Alerts;
use App\Services\Health\SchedulerHealth;
use App\Services\Notifications\Digest;
use App\Services\Notifications\Preferences;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use App\Support\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.1.11: the optional daily email summary. Today: Monday 14 December 2026, 09:00 in Athens. */
class DigestTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
        app()->setLocale('en');
    }

    private function mailOn(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hub@example.test']);
        app(Settings::class)->set('mail', ['sending_enabled' => true]);
        Mail::fake();
    }

    private function person(array $over = []): User
    {
        return $this->makeUser(['employee'], $over + ['locale' => 'en', 'email' => 'nina@example.test', 'name' => 'Nina']);
    }

    private function digest(): Digest
    {
        return app(Digest::class);
    }

    private function subscribe(User $user, int $hour = 8, bool $weekdays = true): User
    {
        $this->digest()->save($user, true, $hour, $weekdays);

        return $user->fresh();
    }

    private function something(User $user): void
    {
        $visitor = app(Visitors::class)->register($user, ['name' => 'Vera Visitor', 'expected_on' => Zone::now()->format('Y-m-d')]);
        $user->notify(new VisitorArrived($visitor));
    }

    private function tick(string $athens): void
    {
        $this->travelTo(Carbon::createFromFormat('Y-m-d H:i', $athens, 'Europe/Athens')->utc());
    }

    // ── Who and when ──────────────────────────────────────────────────────────────────

    public function test_it_is_off_until_switched_on(): void
    {
        $me = $this->person();

        $this->assertSame(['on' => false, 'hour' => 8, 'weekdays' => true], $this->digest()->settings($me));
        $this->assertFalse($this->digest()->isDue($me));
        $this->mailOn();
        $this->something($me);
        $this->assertSame(0, $this->digest()->run());
        Mail::assertNothingSent();
    }

    public function test_it_is_due_from_the_chosen_hour_once_a_day_and_not_on_weekends(): void
    {
        $me = $this->subscribe($this->person(), 10);

        $this->assertFalse($this->digest()->isDue($me), '09:00 is before 10:00');
        $this->tick('2026-12-14 10:05');
        $this->assertTrue($this->digest()->isDue($me->fresh()));
        $this->tick('2026-12-14 18:00');
        $this->assertTrue($this->digest()->isDue($me->fresh()), 'late is better than never');
        $this->tick('2026-12-19 10:05'); // Saturday
        $this->assertFalse($this->digest()->isDue($me->fresh()));
        $this->assertTrue($this->digest()->isDue($this->subscribe($me, 10, false)));
    }

    public function test_it_tells_what_arrived_and_is_still_unread_and_what_another_app_says_waits(): void
    {
        $this->mailOn();
        $me = $this->subscribe($this->person());
        $this->travelTo(now()->addMinutes(5));
        $this->something($me);
        [$app] = app(Alerts::class)->connect('Training', 'training');
        app(Alerts::class)->receive($app, ['mode' => 'replace', 'alerts' => [['email' => 'nina@example.test', 'reference' => 'r', 'title' => 'Security training is due', 'url' => 'https://training.example.test/', 'due_on' => '2027-01-15']]]);

        $this->assertSame(1, $this->digest()->run());

        Mail::assertSent(DigestMail::class, function (DigestMail $mail) {
            $html = $mail->render();

            return $mail->hasTo('nina@example.test') && str_contains($html, 'Vera Visitor has arrived') && str_contains($html, 'Security training is due')
                && str_contains($html, 'due by 15/01/2027') && str_contains($html, 'https://training.example.test/') && str_contains($html, 'notifications/settings');
        });
    }

    public function test_it_goes_once_a_day_and_does_not_repeat_old_news(): void
    {
        $this->mailOn();
        $me = $this->subscribe($this->person());
        $this->travelTo(now()->addMinute());
        $this->something($me);

        $this->assertSame(1, $this->digest()->run());
        $this->assertSame(0, $this->digest()->run(), 'not twice on the same day');

        $this->tick('2026-12-15 09:00');
        $this->assertSame(0, $this->digest()->run(), 'yesterday\'s news is not told again');

        $this->travelTo(now()->addMinute());
        $this->something($me->fresh());
        $this->tick('2026-12-16 09:00');
        $this->assertSame(1, $this->digest()->run());
    }

    public function test_what_has_been_read_is_left_out(): void
    {
        $this->mailOn();
        $me = $this->subscribe($this->person());
        $this->travelTo(now()->addMinute());
        $this->something($me);
        $me->unreadNotifications->markAsRead();

        $this->assertSame(0, $this->digest()->run());
        Mail::assertNothingSent();
        $this->assertSame('2026-12-14', $me->fresh()->pref('digest_state.sent_on'), 'the day still counts as done');
    }

    public function test_nothing_goes_without_working_email_and_it_is_tried_later(): void
    {
        $me = $this->subscribe($this->person());
        $this->travelTo(now()->addMinute());
        $this->something($me);
        Mail::fake();

        $this->assertSame(0, $this->digest()->run());
        $this->assertNull($me->fresh()->pref('digest_state.sent_on'));

        $this->mailOn();
        $this->assertSame(1, $this->digest()->run());
    }

    public function test_people_who_left_get_nothing(): void
    {
        $this->mailOn();
        $gone = $this->subscribe($this->person());
        $this->travelTo(now()->addMinute());
        $this->something($gone);
        $gone->update(['is_active' => false]);

        $this->assertSame(0, $this->digest()->run());
    }

    public function test_it_is_written_in_the_persons_language(): void
    {
        $this->mailOn();
        $me = $this->subscribe($this->person(['locale' => 'el']));
        $this->travelTo(now()->addMinute());
        $this->something($me);

        $this->digest()->run();

        Mail::assertSent(DigestMail::class, fn (DigestMail $m) => $m->locale === 'el' && str_contains($m->render(), 'Νέα στο κουδούνι'));
    }

    public function test_the_job_is_scheduled_and_watched(): void
    {
        $this->assertArrayHasKey('notifications:digest', SchedulerHealth::TASKS);
        $this->assertStringContainsString('notifications:digest', implode("\n", array_map(fn ($e) => (string) $e->command, app(Schedule::class)->events())));
        $this->assertSame(0, Artisan::call('notifications:digest'));
    }

    // ── The page ──────────────────────────────────────────────────────────────────────

    public function test_it_is_switched_on_and_off_on_the_notification_page(): void
    {
        $me = $this->person();
        $page = Livewire::actingAs($me)->test(NotificationSettings::class)->assertSee('Daily email summary')->assertDontSee('Around')
            ->set('digestOn', true)->assertSee('Around')->set('digestHour', 7)->set('digestWeekdays', false)->assertHasNoErrors();

        $this->assertSame(['on' => true, 'hour' => 7, 'weekdays' => false], $this->digest()->settings($me->fresh()));

        $page->set('digestOn', false);
        $this->assertSame(['on' => false, 'hour' => 8, 'weekdays' => true], $this->digest()->settings($me->fresh()));
    }

    public function test_other_choices_do_not_undo_the_summary_and_reset_does(): void
    {
        $me = $this->subscribe($this->person());
        app(Preferences::class)->set($me, 'board_comment', 'push', true);
        app(Preferences::class)->setQuiet($me, '22:00', '07:00');
        $this->assertTrue($this->digest()->settings($me->fresh())['on']);

        app(Preferences::class)->reset($me->fresh());
        $this->assertFalse($this->digest()->settings($me->fresh())['on']);
    }

    public function test_an_odd_hour_is_refused(): void
    {
        Livewire::actingAs($this->person())->test(NotificationSettings::class)->set('digestOn', true)->set('digestHour', 3)->assertHasErrors('digestHour');
    }
}
