<?php

namespace App\Livewire\Onboarding;

use App\Models\Onboarding;
use App\Services\Onboarding\Onboardings;
use Livewire\Component;

/** On the home page: steps for new starters that wait for this person, and (for a new starter) how far their own first days are. */
class TodayWidget extends Component
{
    public function render(Onboardings $onboardings)
    {
        $me = auth()->user();
        if (! $me || ! $me->is_active || ! $me->can('onboarding.use')) {
            return '<div></div>';
        }
        $waiting = $onboardings->waiting($me);
        $mine = Onboarding::active()->where('user_id', $me->id)->with('items')->first();
        if ($waiting->isEmpty() && ! $mine) {
            return '<div></div>';
        }
        [$done, $total] = $mine ? $onboardings->progress($mine) : [0, 0];

        return view('livewire.onboarding.today-widget', [
            'waiting' => $waiting->take(3), 'count' => $waiting->count(), 'mine' => $mine, 'done' => $done, 'total' => $total,
        ]);
    }
}
