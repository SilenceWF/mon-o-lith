<?php

namespace App\Livewire\Planner;

use App\Models\Reminder;
use App\Models\Todo;
use App\Services\Rooms\Zone;
use Livewire\Component;

/** "Today" on the home page: what is due or overdue, and the reminders of the next day. Only for the signed-in person's own items. */
class TodayWidget extends Component
{
    public function render()
    {
        $me = auth()->user();
        if (! $me || ! $me->is_active || ! $me->can('planner.use')) {
            return '<div></div>';
        }
        $today = Zone::now()->format('Y-m-d');

        return view('livewire.planner.today-widget', [
            'todos' => Todo::of($me)->open()->whereNotNull('due_on')->where('due_on', '<=', $today)->orderBy('due_on')->orderByDesc('important')->limit(5)->get(),
            'todoCount' => Todo::of($me)->open()->whereNotNull('due_on')->where('due_on', '<=', $today)->count(),
            'reminders' => Reminder::of($me)->coming()->where('remind_at', '<', now()->addDay())->orderBy('remind_at')->limit(3)->get(),
            'today' => $today,
        ]);
    }
}
