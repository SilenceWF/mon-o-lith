<?php

namespace App\Livewire;

use App\Models\HubApp;
use App\Modules\ModuleRegistry;
use App\Support\SunScene;
use Livewire\Component;

/** The Hub's front door: a greeting, the app tiles this person may see, and module widgets (e.g. rooms now). */
class Home extends Component
{
    /** What the illustrated header shows: "auto" follows the sun, or one of the four scenes the person chose and the Hub remembers. */
    public string $scene = 'auto';

    public function mount(): void
    {
        $user = auth()->user();
        $saved = $user ? $user->pref('home.scene') : session('home.scene');
        $this->scene = in_array($saved, [...SunScene::SCENES, 'auto'], true) ? $saved : 'auto';
    }

    /** Pick a scene (or "auto" to follow the sun again). Kept on the account, or in the session for visitors. */
    public function setScene(string $scene): void
    {
        if (! in_array($scene, [...SunScene::SCENES, 'auto'], true)) {
            return;
        }
        $this->scene = $scene;
        if ($user = auth()->user()) {
            $user->setPref('home.scene', $scene === 'auto' ? null : $scene);
        } else {
            session(['home.scene' => $scene]);
        }
    }

    public function render(ModuleRegistry $modules, SunScene $sun)
    {
        $user = auth()->user();
        $tiles = HubApp::enabled()->orderBy('sort_order')->get()->filter(fn (HubApp $t) => $t->visibleTo($user))->values();

        return view('livewire.home', [
            'user' => $user,
            'tiles' => $tiles,
            'part' => $sun->clockPart(), // the greeting follows the clock
            'picture' => $this->scene === 'auto' ? $sun->part() : $this->scene, // the picture follows the sun, or the choice
            'widgets' => $modules->homeWidgets(),
            'hiddenTiles' => $user ? 0 : HubApp::enabled()->where('visibility', '!=', 'public')->count(),
        ])->title(__('ui.nav.home'));
    }
}
