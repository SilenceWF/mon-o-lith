<?php

namespace App\Services\Health;

use App\Models\Room;
use App\Models\SchedulerRun;
use App\Services\EntraSync;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Is the scheduler (cron, or the Windows task) really running, and did each job finish? The Hub depends on it for reminders,
 * deadline alerts, the equipment overdue notices and for deleting old personal data, and a stopped scheduler fails silently.
 *
 * Every job's last run is written down (see the listener) and a heartbeat job runs every minute. "Late" means: not seen for
 * more than a few times its usual interval.
 */
class SchedulerHealth
{
    public const HEARTBEAT = 'hub:heartbeat';

    /** command => seconds between runs. The label is admin.health.tasks.<command>. */
    public const TASKS = [
        'hub:heartbeat' => 60,
        'reminders:dispatch' => 60,
        'assets:remind-overdue' => 900,
        'entra:sync' => 86400,
        'rooms:extend-series' => 86400,
        'boards:prune' => 86400,
        'visitors:purge' => 86400,
        'presence:purge' => 86400,
        'privacy:prune' => 86400,
        'notifications:digest' => 3600,
        'privacy:anonymise-leavers' => 86400,
        'assets:remind-deadlines' => 86400,
        'hub:backup' => 86400,
        'rooms:release-no-shows' => 60,
        'announcements:publish' => 60,
    ];

    /** The scheduler as a whole is "late" after this many seconds without a heartbeat, and "down" after the second figure. */
    public const LATE_AFTER = 180;

    public const DOWN_AFTER = 600;

    public static function nameOf(Event $task): string
    {
        if (is_string($task->command) && preg_match('/artisan[\'"]?\s+([a-z0-9:_-]+)/i', $task->command, $m)) {
            return $m[1];
        }

        return mb_substr((string) ($task->description ?: 'closure'), 0, 80);
    }

    public function started(string $task): void
    {
        $run = SchedulerRun::firstOrNew(['task' => $task]);
        $run->fill(['started_at' => now(), 'status' => 'running'])->save();
    }

    public function finished(string $task, int $ms, int $exitCode): void
    {
        $run = SchedulerRun::firstOrNew(['task' => $task]);
        $ok = $exitCode === 0;
        $run->fill([
            'finished_at' => now(), 'duration_ms' => $ms, 'status' => $ok ? 'ok' : 'failed', 'runs' => $run->runs + 1,
            'message' => $ok ? null : "exit code $exitCode",
        ] + ($ok ? ['succeeded_at' => now()] : []))->save();
    }

    public function failed(string $task, Throwable $e): void
    {
        $run = SchedulerRun::firstOrNew(['task' => $task]);
        $run->fill(['finished_at' => now(), 'status' => 'failed', 'runs' => $run->runs + 1, 'message' => mb_substr($e::class.': '.$e->getMessage(), 0, 300)])->save();
    }

    /** ok | late | down | never (nothing has run yet: a fresh install) */
    public function status(): string
    {
        $beat = SchedulerRun::where('task', self::HEARTBEAT)->value('succeeded_at');
        if (! $beat) {
            return 'never';
        }
        $age = Carbon::parse($beat)->diffInSeconds(now(), true);

        return $age <= self::LATE_AFTER ? 'ok' : ($age <= self::DOWN_AFTER ? 'late' : 'down');
    }

    public function lastBeat(): ?Carbon
    {
        $beat = SchedulerRun::where('task', self::HEARTBEAT)->value('succeeded_at');

        return $beat ? Carbon::parse($beat) : null;
    }

    /**
     * One row per job: what it is, when it last ran, and whether that is in order.
     *
     * @return array<int, array{task: string, every: int, last: ?Carbon, status: string, message: ?string, ms: ?int, optional: bool, state: string}>
     */
    public function tasks(): array
    {
        $runs = SchedulerRun::all()->keyBy('task');
        $schedulerUp = in_array($this->status(), ['ok', 'late'], true);
        $rows = [];
        foreach (self::TASKS as $task => $every) {
            $run = $runs[$task] ?? null;
            $optional = ($task === 'entra:sync' && ! $this->entraOn()) || ($task === 'hub:backup' && ! config('portal.backup.enabled'))
                || ($task === 'rooms:release-no-shows' && ! Room::where('checkin_minutes', '>', 0)->exists());
            $last = $run?->succeeded_at;
            $age = $last ? $last->diffInSeconds(now(), true) : null;
            $state = match (true) {
                $optional => 'off',
                $run?->status === 'failed' => 'failed',
                $last === null => $schedulerUp ? 'waiting' : 'never',
                $age > max($every * 3, 300) + ($every >= 86400 ? 7200 : 0) => 'late',
                default => 'ok',
            };
            $rows[] = ['task' => $task, 'every' => $every, 'last' => $last, 'status' => $run?->status ?? 'never', 'message' => $run?->message, 'ms' => $run?->duration_ms, 'optional' => $optional, 'state' => $state];
        }

        return $rows;
    }

    /** The one word for everything: ok, degraded (a job failed or is late), down or never (nothing has run yet). */
    public function overall(): string
    {
        $scheduler = $this->status();
        if (in_array($scheduler, ['down', 'never'], true)) {
            return $scheduler;
        }
        $bad = collect($this->tasks())->contains(fn ($t) => in_array($t['state'], ['failed', 'late'], true));

        return $scheduler === 'late' || $bad ? 'degraded' : 'ok';
    }

    private function entraOn(): bool
    {
        try {
            return app(EntraSync::class)->enabled();
        } catch (Throwable) {
            return false;
        }
    }
}
