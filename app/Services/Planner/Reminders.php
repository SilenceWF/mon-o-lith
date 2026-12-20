<?php

namespace App\Services\Planner;

use App\Models\Reminder;
use App\Models\User;
use App\Notifications\ReminderDue;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Delivers reminders that have come due and moves repeating ones on.
 *
 * Delivery is claimed with a single conditional UPDATE, so two scheduler runs (or two servers) can never deliver the
 * same occurrence twice, and a failure while notifying never causes a second attempt. A repeating reminder skips the
 * occurrences it missed while nothing was running instead of firing them all at once.
 */
class Reminders
{
    /** @return int how many reminders were delivered */
    public function dispatchDue(): int
    {
        $delivered = 0;
        Reminder::query()->due()->with('user')->orderBy('remind_at')->chunkById(100, function ($reminders) use (&$delivered) {
            foreach ($reminders as $reminder) {
                if ($this->fire($reminder)) {
                    $delivered++;
                }
            }
        });

        return $delivered;
    }

    private function fire(Reminder $reminder): bool
    {
        $next = $reminder->repeat ? $this->nextAfter($reminder->localAt(), $reminder->repeat, Zone::now()) : null;

        $claimed = Reminder::query()->whereKey($reminder->id)
            ->where('remind_at', $reminder->getRawOriginal('remind_at'))
            ->where(fn ($q) => $q->whereNull('fired_at')->orWhereColumn('fired_at', '<', 'remind_at'))
            ->update(['fired_at' => now()] + ($next ? ['remind_at' => $next->utc()] : []));
        if (! $claimed) {
            return false;
        }

        $user = $reminder->user;
        if ($user instanceof User && $user->is_active) {
            try {
                $user->notify(new ReminderDue($reminder));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return true;
    }

    /**
     * Remind me again: in an hour, or tomorrow at nine. Only for a reminder that has been delivered and does not repeat.
     *
     * @return CarbonImmutable the new time (UTC)
     */
    public function snooze(Reminder $reminder, string $when = 'hour'): CarbonImmutable
    {
        abort_unless($reminder->repeat === null && $reminder->remind_at->lte(now()), 422);
        $at = $when === 'tomorrow' ? Zone::utc(Zone::now()->addDay()->format('Y-m-d'), '09:00') : CarbonImmutable::now()->addHour();
        $reminder->update(['remind_at' => $at]);

        return $at;
    }

    /**
     * The first occurrence after $after (default: after $from itself), in local wall-clock time so a 09:00 reminder
     * stays at 09:00 across the change to or from summer time.
     */
    public function nextAfter(CarbonImmutable $from, string $repeat, ?CarbonImmutable $after = null): CarbonImmutable
    {
        $after ??= $from;
        $next = $from;
        for ($i = 0; $i < 4000; $i++) {
            $next = match ($repeat) {
                'daily' => $next->addDay(),
                'weekdays' => $this->nextWeekday($next),
                'weekly' => $next->addWeek(),
                'monthly' => $from->addMonthsNoOverflow($i + 1),
                default => throw new \InvalidArgumentException("Unknown repeat '$repeat'."),
            };
            if ($next > $after) {
                return $next;
            }
        }

        return $next;
    }

    private function nextWeekday(CarbonImmutable $day): CarbonImmutable
    {
        do {
            $day = $day->addDay();
        } while ($day->isWeekend());

        return $day;
    }
}
