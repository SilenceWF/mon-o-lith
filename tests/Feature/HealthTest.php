<?php

namespace Tests\Feature;

use App\Models\SchedulerRun;
use App\Services\Health\SchedulerHealth;
use App\Support\SystemCheck;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Is the scheduler running, did each job finish, and can IT watch it. */
class HealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        Cache::flush();
    }

    private function health(): SchedulerHealth
    {
        return app(SchedulerHealth::class);
    }

    private function beat(int $secondsAgo): void
    {
        SchedulerRun::updateOrCreate(['task' => 'hub:heartbeat'], ['succeeded_at' => now()->subSeconds($secondsAgo), 'finished_at' => now()->subSeconds($secondsAgo), 'status' => 'ok', 'runs' => 1]);
    }

    private function ran(string $task, int $secondsAgo, string $status = 'ok'): void
    {
        SchedulerRun::updateOrCreate(['task' => $task], ['succeeded_at' => $status === 'ok' ? now()->subSeconds($secondsAgo) : null, 'finished_at' => now()->subSeconds($secondsAgo), 'status' => $status, 'runs' => 1, 'message' => $status === 'failed' ? 'Boom' : null]);
    }

    public function test_the_scheduler_is_judged_by_its_heartbeat(): void
    {
        $this->assertSame('never', $this->health()->status(), 'a fresh install');
        $this->beat(20);
        $this->assertSame('ok', $this->health()->status());
        $this->beat(300);
        $this->assertSame('late', $this->health()->status());
        $this->beat(3600);
        $this->assertSame('down', $this->health()->status());
    }

    public function test_every_scheduled_job_is_written_down_when_the_scheduler_runs_it(): void
    {
        $schedule = app(Schedule::class);
        $event = collect($schedule->events())->first(fn ($e) => str_contains((string) $e->command, 'hub:heartbeat'));
        $this->assertNotNull($event, 'the heartbeat is scheduled every minute');
        $this->assertSame('* * * * *', $event->expression);

        event(new ScheduledTaskStarting($event));
        $this->assertSame('running', SchedulerRun::firstWhere('task', 'hub:heartbeat')->status);
        event(new ScheduledTaskFinished($event, 0.012));
        $run = SchedulerRun::firstWhere('task', 'hub:heartbeat');
        $this->assertSame(['ok', 1, 12], [$run->status, $run->runs, $run->duration_ms]);
        $this->assertNotNull($run->succeeded_at);
        $this->assertSame('ok', $this->health()->status());

        event(new ScheduledTaskFailed($event, new \RuntimeException('disk full')));
        $run = SchedulerRun::firstWhere('task', 'hub:heartbeat')->fresh();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('disk full', $run->message);
        $this->assertNotNull($run->succeeded_at, 'the last success is kept');
    }

    public function test_the_heartbeat_command_exists_and_succeeds(): void
    {
        $this->assertSame(0, Artisan::call('hub:heartbeat'));
    }

    public function test_each_job_is_ok_late_failed_or_waiting(): void
    {
        $this->beat(10);
        $this->ran('reminders:dispatch', 30);
        $this->ran('assets:remind-overdue', 8000);            // every 15 minutes, last 2 h ago: late
        $this->ran('visitors:purge', 3600 * 5);               // daily, 5 h ago: fine
        $this->ran('boards:prune', 3600 * 40, 'failed');      // failed
        $by = collect($this->health()->tasks())->keyBy('task');

        $this->assertSame('ok', $by['reminders:dispatch']['state']);
        $this->assertSame('late', $by['assets:remind-overdue']['state']);
        $this->assertSame('ok', $by['visitors:purge']['state']);
        $this->assertSame('failed', $by['boards:prune']['state']);
        $this->assertSame('waiting', $by['rooms:extend-series']['state'], 'the scheduler runs, its first turn has not come');
        $this->assertSame('off', $by['entra:sync']['state'], 'Microsoft 365 sync is not switched on');
        $this->assertSame('degraded', $this->health()->overall());
    }

    public function test_a_stopped_scheduler_makes_everything_down_and_never_ran_jobs_never(): void
    {
        $this->beat(7200);
        $this->assertSame('down', $this->health()->overall());
        $this->assertSame('never', collect($this->health()->tasks())->firstWhere('task', 'visitors:purge')['state']);
    }

    // ── The page and the banner ───────────────────────────────────────────────────────

    public function test_the_page_is_for_administrators_and_says_what_is_wrong(): void
    {
        $employee = $this->makeUser(['employee'], ['locale' => 'en']);
        $this->actingAs($employee)->get('/admin/health')->assertForbidden();

        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $this->beat(3600);
        $this->actingAs($admin)->get('/admin/health')->assertOk()->assertSee('Scheduler: not running')->assertSee('php artisan schedule:run')->assertSee('Deliver reminders');

        $this->beat(5);
        $this->ran('reminders:dispatch', 5);
        $this->get('/admin/health')->assertOk()->assertSee('Scheduler: running')->assertSee('Heartbeat');
    }

    public function test_administrators_see_a_banner_when_the_scheduler_is_not_running_and_others_do_not(): void
    {
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $employee = $this->makeUser(['employee'], ['locale' => 'en']);

        $this->beat(3600);
        $this->actingAs($admin)->get('/')->assertSee('The scheduler is not running');
        Cache::flush();
        $this->actingAs($employee)->get('/')->assertOk()->assertDontSee('The scheduler is not running');

        $this->beat(5);
        Cache::flush();
        $this->actingAs($admin)->get('/')->assertOk()->assertDontSee('The scheduler is not running');
    }

    public function test_the_system_check_lists_the_scheduler_too(): void
    {
        app()->setLocale('en');
        $this->beat(5);
        $row = collect(app(SystemCheck::class)->report())->firstWhere('key', 'scheduler');
        $this->assertTrue($row['ok']);
    }

    // ── The address for IT's monitoring ──────────────────────────────────────────────

    public function test_the_health_address_does_not_exist_without_a_token(): void
    {
        config(['portal.health.token' => null]);
        $this->getJson('/health')->assertNotFound();
        $this->getJson('/health?token=')->assertNotFound();
    }

    public function test_it_answers_200_when_in_order_and_503_when_down_and_only_to_the_token(): void
    {
        config(['portal.health.token' => 'secret-token-123']);
        $this->getJson('/health')->assertUnauthorized();
        $this->getJson('/health?token=nope')->assertUnauthorized();
        $this->withToken('wrong')->getJson('/health')->assertUnauthorized();

        $this->beat(7200);
        $this->withToken('secret-token-123')->getJson('/health')->assertStatus(503)->assertJsonPath('status', 'down');

        $this->beat(5);
        $this->ran('reminders:dispatch', 5);
        $this->withToken('secret-token-123')->getJson('/health')->assertOk()->assertJsonPath('status', 'ok')->assertJsonPath('database', 'ok')
            ->assertJsonPath('scheduler.status', 'ok')->assertJsonStructure(['late', 'failed', 'time', 'version', 'scheduler' => ['last_heartbeat']]);
        $this->getJson('/health?token=secret-token-123')->assertOk(); // monitors that cannot send headers

        $this->ran('boards:prune', 60, 'failed');
        $this->withToken('secret-token-123')->getJson('/health')->assertOk()->assertJsonPath('status', 'degraded')->assertJsonPath('failed', ['boards:prune']);
        $this->assertStringNotContainsString('@', $this->withToken('secret-token-123')->getJson('/health')->getContent(), 'no personal data');
    }
}
