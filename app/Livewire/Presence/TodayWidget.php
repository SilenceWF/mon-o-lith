<?php

namespace App\Livewire\Presence;

use App\Models\Presence as Row;
use App\Services\Presence\Presence;
use Livewire\Component;

/** On the home page: one tap says where you are today, and how many colleagues said they are in the office. */
class TodayWidget extends Component
{
    public function choose(string $status, Presence $presence): void
    {
        $me = auth()->user();
        abort_unless($me && $me->is_active && $me->can('presence.use'), 403);
        $presence->toggle($me, Presence::today(), $status);
    }

    public function render(Presence $presence)
    {
        $me = auth()->user();
        if (! $me || ! $me->is_active || ! $me->can('presence.use')) {
            return '<div></div>';
        }

        return view('livewire.presence.today-widget', [
            'mine' => $presence->plan($me)[Presence::today()] ?? null, 'statuses' => Row::STATUSES, 'inOffice' => $presence->counts()['office'],
            'canBrowse' => $me->can('directory.browse'),
        ]);
    }
}
