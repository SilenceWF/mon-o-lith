<?php

namespace App\Services\MyDay;

use App\Models\AssetDeadline;
use App\Models\AssetLoan;
use App\Models\Booking;
use App\Models\Reminder;
use App\Models\Todo;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Alerts\Alerts;
use App\Services\Assets\Deadlines;
use App\Services\Assets\Equipment;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * One person's day in one list: meetings, visitors they expect, reminders, to-dos, equipment due back and deadlines, in the
 * order they happen, plus what waits for their decision. Only what the person may see, only their own.
 *
 * Each entry: kind, time ("H:i" or null for "sometime today"), until, title, detail, url, icon, tone (null|warn|bad|ok), and for
 * to-dos an id to tick off.
 */
class MyDay
{
    /**
     * @return array{date: string, today: bool, decisions: array, overdue: array, schedule: array, anytime: array, summary: array<string, int>}
     */
    public function for(User $me, string $date): array
    {
        $today = Zone::now()->format('Y-m-d');
        $isToday = $date === $today;
        $timed = [];
        $anytime = [];
        $overdue = [];
        $decisions = [];

        // Meetings I am in (booked by me or for me), hours only.
        $dayStart = Zone::dayStartUtc($date);
        $meetings = Booking::with(['room', 'type'])->holding()->overlapping($dayStart, $dayStart->addDay())
            ->where(fn ($q) => $q->where('user_id', $me->id)->orWhere('created_by', $me->id))->orderBy('starts_at')->get();
        foreach ($meetings as $b) {
            $start = $b->localStart();
            $timed[] = [
                'kind' => 'meeting', 'time' => $start->format('Y-m-d') < $date ? '00:00' : $start->format('H:i'), 'until' => $b->localEnd()->format('H:i'),
                'title' => $b->title, 'detail' => $b->room->label().($b->isTentative() ? ' · '.__('myday.waiting_approval') : ''),
                'url' => route('rooms.index', ['date' => $date, 'room' => $b->room_id]), 'icon' => 'bx-calendar', 'tone' => $b->isTentative() ? 'warn' : null,
            ];
        }

        // People I expect.
        if (app(Visitors::class)->canUse($me)) {
            foreach (Visitor::onDay($date)->live()->hostedBy($me)->inDayOrder()->get() as $v) {
                $entry = [
                    'kind' => 'visitor', 'time' => $v->expected_time, 'until' => null, 'title' => $v->name.($v->company ? ' · '.$v->company : ''),
                    'detail' => __('visitors.status.'.$v->status()).($v->arrived_at ? ' · '.__('visitors.arrived_at', ['time' => local_dt($v->arrived_at, 'H:i')]) : ''),
                    'url' => route('visitors.index'), 'icon' => 'bx-id-card', 'tone' => $v->status() === Visitor::ARRIVED ? 'ok' : null,
                ];
                $v->expected_time ? $timed[] = $entry : $anytime[] = $entry;
            }
        }

        if ($me->can('planner.use')) {
            $from = $dayStart;
            foreach (Reminder::of($me)->where('remind_at', '>=', $from)->where('remind_at', '<', $from->addDay())->orderBy('remind_at')->get() as $r) {
                $timed[] = ['kind' => 'reminder', 'time' => Zone::local($r->remind_at)->format('H:i'), 'until' => null, 'title' => $r->title, 'detail' => $r->notes ? Str::limit($r->notes, 80) : null,
                    'url' => route('planner.reminders'), 'icon' => 'bx-bell', 'tone' => null];
            }
            $todos = Todo::of($me)->open()->whereNotNull('due_on')->where('due_on', '<=', $date)->orderBy('due_on')->orderByDesc('important')->get();
            foreach ($todos as $t) {
                $row = ['kind' => 'todo', 'time' => null, 'until' => null, 'title' => $t->title, 'detail' => $t->important ? __('planner.todos.important') : null,
                    'url' => route('planner.todos'), 'icon' => 'bx-check-square', 'tone' => null, 'todo' => $t->id];
                $late = $t->due_on->format('Y-m-d') < $date;
                if ($late && $isToday) {
                    $overdue[] = $row + ['detail2' => __('myday.due_on', ['date' => $t->due_on->format('d/m')])] + ['tone' => 'bad'];
                } elseif (! $late) {
                    $anytime[] = $row;
                }
            }
        }

        // Equipment I have that is due back, and the dates that run out on things I look after.
        $equipment = app(Equipment::class);
        if ($equipment->canView($me)) {
            foreach (AssetLoan::open()->where('user_id', $me->id)->whereNotNull('expected_return_at')->with('asset')->get() as $loan) {
                $back = Zone::local($loan->expected_return_at);
                $day = $back->format('Y-m-d');
                if ($day === $date || ($isToday && $day < $today)) {
                    $row = ['kind' => 'equipment', 'time' => $day === $date ? $back->format('H:i') : null, 'until' => null, 'title' => __('myday.bring_back', ['name' => $loan->asset->name]),
                        'detail' => $day < $date ? __('assets.state.overdue') : null, 'url' => route('assets.mine'), 'icon' => $loan->asset->category?->icon ?? 'bx-laptop', 'tone' => $day < $date ? 'bad' : null];
                    if ($day === $date) {
                        $timed[] = $row;
                    } else {
                        $overdue[] = $row;
                    }
                }
            }
        }
        if (app(Deadlines::class)->can($me)) {
            foreach (AssetDeadline::with('asset')->whereHas('asset', fn ($q) => $q->where('is_active', true))->where('due_on', '<=', $date)->orderBy('due_on')->get() as $d) {
                $late = $d->due_on->format('Y-m-d') < $date;
                if ($late && ! $isToday) {
                    continue;
                }
                $row = ['kind' => 'deadline', 'time' => null, 'until' => null, 'title' => $d->asset->name.': '.$d->label(),
                    'detail' => $late ? trans_choice('assets.deadlines.overdue_by', abs($d->daysLeft($date)), ['count' => abs($d->daysLeft($date))]) : __('assets.deadlines.notify.today'),
                    'url' => route('assets.deadlines'), 'icon' => 'bx-calendar-exclamation', 'tone' => $late ? 'bad' : 'warn'];
                $late ? $overdue[] = $row : $anytime[] = $row;
            }
        }

        // What waits for my decision (only shown on today: it is not about a day).
        if ($isToday) {
            foreach (app(Alerts::class)->openFor($me) as $alert) {
                $decisions[] = ['kind' => 'alert', 'time' => null, 'until' => null, 'title' => $alert->heading(), 'detail' => $alert->app->name.($alert->due_on ? ' · '.__('integrations.banner.due', ['date' => $alert->due_on->format('d/m')]) : ''),
                    'url' => $alert->url ?: route('home'), 'icon' => 'bx-bell', 'tone' => $alert->isOverdue($date) ? 'bad' : 'warn'];
            }
            $pending = app(Bookings::class)->pendingFor($me);
            foreach ($pending->take(5) as $b) {
                $decisions[] = ['kind' => 'approval', 'time' => null, 'until' => null, 'title' => $b->title, 'detail' => $b->owner?->name.' · '.$b->room->label().' · '.local_dt($b->starts_at, 'd/m H:i'),
                    'url' => route('rooms.approvals'), 'icon' => 'bx-check-shield', 'tone' => 'warn'];
            }
            $more = $pending->count() - count(array_filter($decisions, fn ($d) => $d['kind'] === 'approval'));
            if ($more > 0) {
                $decisions[] = ['kind' => 'approval', 'time' => null, 'until' => null, 'title' => __('myday.more_requests', ['count' => $more]), 'detail' => null, 'url' => route('rooms.approvals'), 'icon' => 'bx-check-shield', 'tone' => 'warn'];
            }
        }

        usort($timed, fn ($a, $b) => [$a['time'], $a['title']] <=> [$b['time'], $b['title']]);

        return [
            'date' => $date, 'today' => $isToday, 'decisions' => $decisions, 'overdue' => $overdue, 'schedule' => $timed, 'anytime' => $anytime,
            'summary' => [
                'meetings' => count(array_filter($timed, fn ($e) => $e['kind'] === 'meeting')),
                'visitors' => count(array_filter(array_merge($timed, $anytime), fn ($e) => $e['kind'] === 'visitor')),
                'todos' => count(array_filter(array_merge($anytime, $overdue), fn ($e) => $e['kind'] === 'todo')),
                'decisions' => count($decisions),
            ],
        ];
    }

    /** Is this a day we can show? Anything else means today. */
    public static function normalise(?string $date): string
    {
        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            return $date;
        }

        return Zone::now()->format('Y-m-d');
    }

    public static function shift(string $date, int $days): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, 'UTC')->addDays($days)->format('Y-m-d');
    }
}
