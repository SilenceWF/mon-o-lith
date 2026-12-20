<?php

namespace App\Listeners;

use App\Services\Health\SchedulerHealth;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Throwable;

/** Writes down when each scheduled job started and how it ended. Never allowed to break the job itself. */
class RecordScheduledTask
{
    public function __construct(private SchedulerHealth $health) {}

    public function handleStarting(ScheduledTaskStarting $event): void
    {
        $this->safely(fn () => $this->health->started(SchedulerHealth::nameOf($event->task)));
    }

    public function handleFinished(ScheduledTaskFinished $event): void
    {
        $this->safely(fn () => $this->health->finished(SchedulerHealth::nameOf($event->task), (int) round($event->runtime * 1000), $event->task->exitCode ?? 0));
    }

    public function handleFailed(ScheduledTaskFailed $event): void
    {
        $this->safely(fn () => $this->health->failed(SchedulerHealth::nameOf($event->task), $event->exception));
    }

    private function safely(callable $do): void
    {
        try {
            $do();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
