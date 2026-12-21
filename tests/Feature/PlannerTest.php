<?php

namespace Tests\Feature;

use App\Livewire\Notifications;
use App\Livewire\Planner\Reminders as RemindersPage;
use App\Livewire\Planner\TodayWidget;
use App\Livewire\Planner\Todos as TodosPage;
use App\Models\Reminder;
use App\Models\Todo;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\ReminderDue;
use App\Services\Planner\Reminders;
use App\Services\Rooms\Zone;
use App\Support\MailStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class PlannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00', 'UTC')); // 09:00 on Monday in Athens
    }

    private function reminder(User $user, string $localAt, array $over = []): Reminder
    {
        [$date, $time] = explode(' ', $localAt);

        return Reminder::create($over + ['user_id' => $user->id, 'title' => 'Send the report', 'remind_at' => Zone::utc($date, $time)]);
    }

    private function dispatchDue(): int
    {
        return app(Reminders::class)->dispatchDue();
    }

    // ── The engine ────────────────────────────────────────────────────────────────────

    public function test_a_reminder_is_delivered_once_when_it_comes_due(): void
    {
        $me = $this->makeUser();
        $r = $this->reminder($me, '2026-12-14 09:30');

        $this->assertSame(0, $this->dispatchDue(), 'not yet');
        $this->travelTo(Carbon::parse('2026-12-14 07:31:00', 'UTC'));
        $this->assertSame(1, $this->dispatchDue());
        $this->assertSame(0, $this->dispatchDue(), 'never twice');

        $this->assertCount(1, $me->notifications);
        $this->assertSame('Send the report', $me->notifications->first()->data['title']);
        $this->assertNotNull($r->fresh()->fired_at);
        $this->assertTrue($r->fresh()->isSent());
    }

    public function test_two_runs_at_the_same_moment_cannot_deliver_the_same_occurrence_twice(): void
    {
        $me = $this->makeUser();
        $r = $this->reminder($me, '2026-12-14 08:00');
        $stale = Reminder::find($r->id); // what a second scheduler run has already loaded

        $this->assertSame(1, $this->dispatchDue());
        $fire = new \ReflectionMethod(Reminders::class, 'fire');
        $this->assertFalse($fire->invoke(app(Reminders::class), $stale));

        $this->assertCount(1, $me->notifications);
    }

    public function test_a_daily_reminder_moves_to_the_next_day_at_the_same_local_time(): void
    {
        $me = $this->makeUser();
        $r = $this->reminder($me, '2026-12-14 08:00', ['repeat' => 'daily']);

        $this->dispatchDue();

        $this->assertSame('2026-12-15 08:00', $r->fresh()->localAt()->format('Y-m-d H:i'));
        $this->assertCount(1, $me->notifications);
        $this->assertSame(0, $this->dispatchDue());
    }

    public function test_missed_days_fire_once_not_once_per_day(): void
    {
        $me = $this->makeUser();
        $r = $this->reminder($me, '2026-12-10 08:00', ['repeat' => 'daily']); // the scheduler was down for four days

        $this->assertSame(1, $this->dispatchDue());

        $this->assertCount(1, $me->notifications);
        $this->assertSame('2026-12-15 08:00', $r->fresh()->localAt()->format('Y-m-d H:i'), 'the next one in the future');
    }

    public function test_the_repeat_rules(): void
    {
        $svc = app(Reminders::class);
        $at = fn (string $s) => CarbonImmutable::parse($s, Zone::tz());

        $this->assertSame('2026-12-21 09:00', $svc->nextAfter($at('2026-12-18 09:00'), 'weekdays')->format('Y-m-d H:i'), 'Friday to Monday');
        $this->assertSame('2026-12-17 09:00', $svc->nextAfter($at('2026-12-16 09:00'), 'weekdays')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-25 09:00', $svc->nextAfter($at('2026-12-18 09:00'), 'weekly')->format('Y-m-d H:i'));
        $this->assertSame('2027-02-28 09:00', $svc->nextAfter($at('2027-01-31 09:00'), 'monthly')->format('Y-m-d H:i'), 'no overflow into March');
        $this->assertSame('2027-03-31 09:00', $svc->nextAfter($at('2027-01-31 09:00'), 'monthly', $at('2027-02-28 09:00'))->format('Y-m-d H:i'), 'and back to the 31st');
        $this->expectException(\InvalidArgumentException::class);
        $svc->nextAfter($at('2026-12-18 09:00'), 'hourly');
    }

    public function test_nine_oclock_stays_nine_oclock_across_the_change_of_summer_time(): void
    {
        $svc = app(Reminders::class);
        $before = CarbonImmutable::parse('2026-10-24 09:00', Zone::tz()); // the clocks go back on 25 October

        $next = $svc->nextAfter($before, 'daily');

        $this->assertSame('2026-10-25 09:00', $next->format('Y-m-d H:i'));
        $this->assertSame('06:00', $before->utc()->format('H:i'));
        $this->assertSame('07:00', $next->utc()->format('H:i'), 'one hour later in UTC');
    }

    public function test_someone_who_left_gets_nothing_but_the_reminder_is_still_closed(): void
    {
        $gone = $this->makeUser(['employee'], ['is_active' => false]);
        $r = $this->reminder($gone, '2026-12-14 08:00');

        $this->assertSame(1, $this->dispatchDue());

        $this->assertCount(0, $gone->notifications);
        $this->assertNotNull($r->fresh()->fired_at);
    }

    public function test_the_email_goes_out_only_when_asked_for_and_the_hub_may_send(): void
    {
        $me = $this->makeUser();
        $wants = $this->reminder($me, '2026-12-14 08:00', ['send_email' => true]);
        $doesNot = $this->reminder($me, '2026-12-14 08:00', ['send_email' => false]);

        $this->mock(MailStatus::class, fn ($m) => $m->shouldReceive('canSend')->andReturn(true));
        $this->assertSame(['database', PushChannel::class, 'mail'], (new ReminderDue($wants))->via($me));
        $this->assertSame(['database', PushChannel::class], (new ReminderDue($doesNot))->via($me));

        $this->mock(MailStatus::class, fn ($m) => $m->shouldReceive('canSend')->andReturn(false));
        $this->assertSame(['database', PushChannel::class], (new ReminderDue($wants))->via($me), 'sending is not switched on');
    }

    public function test_the_scheduled_command_runs(): void
    {
        $me = $this->makeUser();
        $this->reminder($me, '2026-12-14 08:00');

        $this->artisan('reminders:dispatch')->expectsOutput('Delivered 1 reminder(s).')->assertSuccessful();
    }

    // ── To-dos ────────────────────────────────────────────────────────────────────────

    public function test_the_pages_need_a_signed_in_person_with_the_permission(): void
    {
        $this->get('/planner/todos')->assertRedirect('/login');
        $this->get('/planner/reminders')->assertRedirect('/login');

        $this->actingAs($this->makeUser([]))->get('/planner/todos')->assertForbidden();
        $this->actingAs($this->makeUser())->get('/planner/todos')->assertOk();
        $this->actingAs($this->makeUser())->get('/planner/reminders')->assertOk();
    }

    public function test_adding_finishing_editing_and_deleting_a_todo(): void
    {
        $me = $this->makeUser();
        $page = Livewire::actingAs($me)->test(TodosPage::class)
            ->set('title', '  Order toner  ')->set('due', '2026-12-16')->set('important', true)->call('add')->assertHasNoErrors();

        $todo = Todo::of($me)->firstOrFail();
        $this->assertSame('Order toner', $todo->title);
        $this->assertSame('2026-12-16', $todo->due_on->format('Y-m-d'));
        $this->assertTrue($todo->important);
        $page->assertSet('title', '');

        $page->call('toggle', $todo->id);
        $this->assertTrue($todo->fresh()->isDone());
        $page->call('toggle', $todo->id);
        $this->assertFalse($todo->fresh()->isDone());

        $page->call('edit', $todo->id)->set('editTitle', 'Order toner and paper')->set('editNotes', 'Ask Dana')->set('editDue', '')->call('save')->assertHasNoErrors();
        $this->assertSame('Order toner and paper', $todo->fresh()->title);
        $this->assertNull($todo->fresh()->due_on);
        $this->assertSame('Ask Dana', $todo->fresh()->notes);

        $page->call('remove', $todo->id);
        $this->assertNull(Todo::find($todo->id));
    }

    public function test_todo_input_is_validated(): void
    {
        Livewire::actingAs($this->makeUser())->test(TodosPage::class)
            ->set('title', '')->call('add')->assertHasErrors('title')
            ->set('title', str_repeat('x', 161))->call('add')->assertHasErrors('title')
            ->set('title', 'ok')->set('due', 'tomorrow')->call('add')->assertHasErrors('due');
    }

    public function test_nobody_can_touch_somebody_elses_todos(): void
    {
        $owner = $this->makeUser();
        $theirs = Todo::create(['user_id' => $owner->id, 'title' => 'Private']);
        $page = Livewire::actingAs($this->makeUser())->test(TodosPage::class);

        $page->assertDontSee('Private');
        foreach (['toggle', 'edit', 'remove'] as $action) {
            $page->call($action, $theirs->id)->assertNotFound();
        }
        $this->assertNotNull(Todo::find($theirs->id));
        $this->assertFalse($theirs->fresh()->isDone());
    }

    public function test_the_edit_id_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($this->makeUser())->test(TodosPage::class)->set('editId', 1);
    }

    public function test_todos_are_grouped_and_done_ones_can_be_cleared(): void
    {
        $me = $this->makeUser();
        Todo::create(['user_id' => $me->id, 'title' => 'Late one', 'due_on' => '2026-12-10']);
        Todo::create(['user_id' => $me->id, 'title' => 'Today one', 'due_on' => '2026-12-14']);
        Todo::create(['user_id' => $me->id, 'title' => 'Later one', 'due_on' => '2026-12-30']);
        Todo::create(['user_id' => $me->id, 'title' => 'Whenever', 'due_on' => null]);
        Todo::create(['user_id' => $me->id, 'title' => 'Finished', 'done_at' => now()]);

        $page = Livewire::actingAs($me)->test(TodosPage::class);
        $page->assertSeeInOrder(['Overdue', 'Late one', 'Today', 'Today one', 'Upcoming', 'Later one', 'No date', 'Whenever'])->assertDontSee('Finished');
        $page->call('clearDone');
        $this->assertNull(Todo::where('title', 'Finished')->first());
        $this->assertSame(4, Todo::of($me)->count());
    }

    public function test_there_is_a_limit_on_open_todos(): void
    {
        $me = $this->makeUser();
        $now = now();
        Todo::insert(array_map(fn ($i) => ['user_id' => $me->id, 'title' => "t$i", 'created_at' => $now, 'updated_at' => $now], range(1, TodosPage::MAX_OPEN)));

        Livewire::actingAs($me)->test(TodosPage::class)->set('title', 'one too many')->call('add')->assertHasErrors('title');
        $this->assertSame(TodosPage::MAX_OPEN, Todo::of($me)->count());
    }

    // ── Reminders page ────────────────────────────────────────────────────────────────

    public function test_a_reminder_typed_in_local_time_is_kept_in_utc(): void
    {
        $me = $this->makeUser();

        Livewire::actingAs($me)->test(RemindersPage::class)
            ->set('title', 'Call the supplier')->set('date', '2026-12-15')->set('time', '10:00')->set('repeat', 'weekly')->call('add')->assertHasNoErrors();

        $r = Reminder::of($me)->firstOrFail();
        $this->assertSame('2026-12-15 08:00', $r->remind_at->utc()->format('Y-m-d H:i'), '10:00 in Athens is 08:00 UTC in winter');
        $this->assertSame('weekly', $r->repeat);
        $this->assertFalse($r->send_email, 'email was not asked for');
    }

    public function test_reminder_input_is_validated(): void
    {
        $page = Livewire::actingAs($this->makeUser())->test(RemindersPage::class);

        $page->set('title', '')->call('add')->assertHasErrors('title');
        $page->set('title', 'x')->set('date', '2026-12-13')->set('time', '10:00')->call('add')->assertHasErrors('date');
        $page->set('date', '2026-12-14')->set('time', '08:00')->call('add')->assertHasErrors('date');
        $page->set('date', '2040-01-01')->set('time', '10:00')->call('add')->assertHasErrors('date');
        $page->set('date', '2026-12-20')->set('time', '25:00')->call('add')->assertHasErrors('time');
        $page->set('time', '10:00')->set('repeat', 'hourly')->call('add')->assertHasErrors('repeat');
        $this->assertSame(0, Reminder::count());
    }

    public function test_email_is_only_stored_when_the_hub_can_send_it(): void
    {
        $me = $this->makeUser();
        $this->mock(MailStatus::class, fn ($m) => $m->shouldReceive('canSend')->andReturn(false));

        Livewire::actingAs($me)->test(RemindersPage::class)->set('title', 'x')->set('date', '2026-12-20')->set('time', '10:00')->set('email', true)->call('add');

        $this->assertFalse(Reminder::of($me)->first()->send_email);
    }

    public function test_a_delivered_reminder_can_be_snoozed_but_not_one_still_waiting_or_repeating(): void
    {
        $me = $this->makeUser();
        $page = Livewire::actingAs($me)->test(RemindersPage::class);
        $sent = $this->reminder($me, '2026-12-14 08:00');
        $this->dispatchDue();
        $waiting = $this->reminder($me, '2026-12-20 09:00');
        $repeating = $this->reminder($me, '2026-12-13 09:00', ['repeat' => 'daily', 'fired_at' => now()]);

        $page->call('snooze', $sent->id, 'hour');
        $this->assertTrue($sent->fresh()->remind_at->gt(now()->addMinutes(59)));
        $this->assertSame(0, $this->dispatchDue(), 'not due yet');

        $page->call('snooze', $waiting->id, 'hour')->assertStatus(422);
        $page->call('snooze', $repeating->id, 'hour')->assertNotFound();
    }

    public function test_nobody_can_see_or_delete_somebody_elses_reminders(): void
    {
        $owner = $this->makeUser();
        $theirs = $this->reminder($owner, '2026-12-20 09:00', ['title' => 'Secret errand']);
        $page = Livewire::actingAs($this->makeUser())->test(RemindersPage::class);

        $page->assertDontSee('Secret errand')->call('remove', $theirs->id)->assertNotFound();
        $this->assertNotNull(Reminder::find($theirs->id));
    }

    // ── The bell and the home widget ──────────────────────────────────────────────────

    public function test_a_delivered_reminder_shows_in_the_bell_and_opening_it_marks_it_read(): void
    {
        $me = $this->makeUser();
        $this->reminder($me, '2026-12-14 08:00', ['title' => 'Stand-up notes']);
        $this->dispatchDue();
        $id = $me->notifications()->first()->id;

        $bell = Livewire::actingAs($me)->test(Notifications::class);
        $bell->assertSee('Stand-up notes')->assertViewHas('unread', 1);
        $bell->call('open', $id)->assertRedirect('/planner/reminders');

        $this->assertSame(0, $me->unreadNotifications()->count());
    }

    public function test_a_notification_can_only_lead_to_a_page_of_this_site(): void
    {
        $me = $this->makeUser();
        $me->notifications()->create(['id' => (string) Str::uuid(), 'type' => ReminderDue::class, 'data' => ['title' => 'x', 'url' => 'https://evil.example/phish']]);
        $me->notifications()->create(['id' => (string) Str::uuid(), 'type' => ReminderDue::class, 'data' => ['title' => 'y', 'url' => '//evil.example']]);

        $bell = Livewire::actingAs($me)->test(Notifications::class);
        foreach ($me->notifications as $n) {
            $bell->call('open', $n->id)->assertNoRedirect();
        }
        $this->assertSame(0, $me->unreadNotifications()->count(), 'still marked read');
    }

    public function test_the_bell_only_ever_touches_ones_own_notifications(): void
    {
        $owner = $this->makeUser();
        $this->reminder($owner, '2026-12-14 08:00');
        $this->dispatchDue();
        $theirs = $owner->notifications()->first();
        $bell = Livewire::actingAs($this->makeUser())->test(Notifications::class);

        $bell->call('markRead', $theirs->id)->call('open', $theirs->id)->assertNoRedirect()->call('markAllRead');

        $this->assertNull($theirs->fresh()->read_at);
        $bell->assertDontSee('Send the report');
    }

    public function test_mark_all_read(): void
    {
        $me = $this->makeUser();
        $this->reminder($me, '2026-12-14 08:00');
        $this->reminder($me, '2026-12-14 08:30');
        $this->dispatchDue();

        Livewire::actingAs($me)->test(Notifications::class)->assertViewHas('unread', 2)->call('markAllRead')->assertViewHas('unread', 0);
    }

    public function test_the_home_widget_shows_what_is_due_for_this_person_only(): void
    {
        $me = $this->makeUser();
        $other = $this->makeUser();
        Todo::create(['user_id' => $me->id, 'title' => 'Mine today', 'due_on' => '2026-12-14']);
        Todo::create(['user_id' => $me->id, 'title' => 'Mine later', 'due_on' => '2026-12-30']);
        Todo::create(['user_id' => $other->id, 'title' => 'Theirs today', 'due_on' => '2026-12-14']);
        $this->reminder($me, '2026-12-14 17:00', ['title' => 'Mine tonight']);

        Livewire::actingAs($me)->test(TodayWidget::class)->assertSee('Mine today')->assertSee('Mine tonight')->assertDontSee('Mine later')->assertDontSee('Theirs today');
    }

    public function test_the_home_widget_is_empty_for_visitors(): void
    {
        Todo::create(['user_id' => $this->makeUser()->id, 'title' => 'Somebody\'s today', 'due_on' => '2026-12-14']);

        Livewire::test(TodayWidget::class)->assertDontSee('Somebody')->assertDontSee('Today');
    }
}
