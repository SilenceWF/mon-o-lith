<?php

namespace App\Livewire\Visitors;

use App\Livewire\Visitors\Concerns\EditsVisitors;
use App\Models\Visitor;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use Livewire\Component;

/** "My visitors": the people a person expects at the front desk, and a quick way to announce another. */
class Index extends Component
{
    use EditsVisitors;

    public function cancel(int $id): void
    {
        app(Visitors::class)->cancel(auth()->user(), Visitor::findOrFail($id));
        $this->dispatch('toast', text: __('visitors.cancelled'));
    }

    /** What is left of a pass for several days. */
    public function cancelPass(int $id): void
    {
        $days = app(Visitors::class)->cancelPass(auth()->user(), Visitor::findOrFail($id));
        $this->dispatch('toast', text: trans_choice('visitors.pass.cancelled', $days, ['count' => $days]));
    }

    public function render(Visitors $visitors)
    {
        $me = auth()->user();
        abort_unless($visitors->canUse($me), 403);

        $today = Zone::now()->format('Y-m-d');
        $mine = Visitor::hostedBy($me)->live()->whereDate('expected_on', '>=', Zone::now()->subDays(14)->format('Y-m-d'))
            ->orderBy('expected_on')->orderByRaw('expected_time is null, expected_time')->orderBy('name')->get();

        // The days of a pass are one card: the day that matters now, with how many days are left.
        $firstDays = Visitor::whereIn('pass_id', $mine->pluck('pass_id')->filter()->unique())->selectRaw('pass_id, min(expected_on) as first_day')->groupBy('pass_id')->pluck('first_day', 'pass_id');
        $mine = $mine->groupBy(fn (Visitor $v) => $v->pass_id ?? 'v'.$v->id)->map(function ($rows) use ($today, $firstDays) {
            $one = Visitor::pick($rows, $today);
            if ($one->isPass()) {
                $one->setAttribute('pass_left', $rows->filter(fn (Visitor $v) => $v->expected_on->format('Y-m-d') >= $today && $v->arrived_at === null)->count());
                $one->setAttribute('pass_first', substr((string) $firstDays[$one->pass_id], 0, 10));
            }

            return $one;
        })->sortBy(fn (Visitor $v) => $v->expected_on->format('Y-m-d').($v->expected_time ?? '99:99').$v->name)->values();

        return view('livewire.visitors.index', [
            'today' => $mine->filter(fn (Visitor $v) => $v->expected_on->format('Y-m-d') === $today)->values(),
            'upcoming' => $mine->filter(fn (Visitor $v) => $v->expected_on->format('Y-m-d') > $today)->values(),
            'earlier' => $mine->filter(fn (Visitor $v) => $v->expected_on->format('Y-m-d') < $today)->sortByDesc('expected_on')->values(),
            'desk' => $visitors->isFrontDesk($me), 'hosts' => $this->hostChoices(), 'invite' => $this->sheet ? $this->inviteInfo() : null,
        ])->title(__('visitors.title'));
    }
}
