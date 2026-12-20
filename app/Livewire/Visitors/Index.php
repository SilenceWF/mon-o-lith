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

    public function render(Visitors $visitors)
    {
        $me = auth()->user();
        abort_unless($visitors->canUse($me), 403);

        $today = Zone::now()->format('Y-m-d');
        $mine = Visitor::hostedBy($me)->live()->whereDate('expected_on', '>=', Zone::now()->subDays(14)->format('Y-m-d'))
            ->orderBy('expected_on')->orderByRaw('expected_time is null, expected_time')->orderBy('name')->get();

        return view('livewire.visitors.index', [
            'today' => $mine->filter(fn (Visitor $v) => $v->expected_on->format('Y-m-d') === $today)->values(),
            'upcoming' => $mine->filter(fn (Visitor $v) => $v->expected_on->format('Y-m-d') > $today)->values(),
            'earlier' => $mine->filter(fn (Visitor $v) => $v->expected_on->format('Y-m-d') < $today)->sortByDesc('expected_on')->values(),
            'desk' => $visitors->isFrontDesk($me), 'hosts' => $this->hostChoices(), 'invite' => $this->sheet ? $this->inviteInfo() : null,
        ])->title(__('visitors.title'));
    }
}
