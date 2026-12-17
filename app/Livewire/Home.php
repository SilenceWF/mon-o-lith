<?php

namespace App\Livewire;

use App\Models\HubApp;
use App\Modules\ModuleRegistry;
use Livewire\Component;

/** The Hub's front door: a greeting, the app tiles this person may see, and module widgets (e.g. rooms now). */
class Home extends Component
{
    public function render(ModuleRegistry $modules)
    {
        $user = auth()->user();
        $tiles = HubApp::enabled()->orderBy('sort_order')->get()->filter(fn (HubApp $t) => $t->visibleTo($user))->values();

        $hour = (int) now(setting('timezone', config('app.timezone')))->format('G');
        $part = match (true) {
            $hour < 5 => 'night',
            $hour < 12 => 'morning',
            $hour < 18 => 'afternoon',
            default => 'evening',
        };

        return view('livewire.home', [
            'user' => $user,
            'tiles' => $tiles,
            'part' => $part,
            'widgets' => $modules->homeWidgets(),
            'hiddenTiles' => $user ? 0 : HubApp::enabled()->where('visibility', '!=', 'public')->count(),
        ])->title(__('ui.nav.home'));
    }
}
