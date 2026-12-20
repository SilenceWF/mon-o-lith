<?php

namespace App\Livewire\Visitors;

use App\Models\Visitor;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use Livewire\Component;

/** "Visitors today" on the home page: the front desk sees how many are expected and on site; a host sees only their own. Nothing when there is nothing. */
class TodayWidget extends Component
{
    public function render(Visitors $visitors)
    {
        $me = auth()->user();
        if (! $visitors->canUse($me)) {
            return '<div></div>';
        }
        $desk = $visitors->isFrontDesk($me);
        $today = Visitor::onDay(Zone::now()->format('Y-m-d'))->live()->inDayOrder();
        if (! $desk) {
            $today->hostedBy($me);
        }
        $list = $today->get();
        if (! $desk && $list->isEmpty()) {
            return '<div></div>';
        }

        return view('livewire.visitors.today-widget', [
            'desk' => $desk, 'list' => $list->take(4),
            'expected' => $list->whereNull('arrived_at')->count(), 'onSite' => $list->whereNotNull('arrived_at')->whereNull('left_at')->count(),
        ]);
    }
}
