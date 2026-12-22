<?php

namespace App\Livewire\Announcements;

use App\Models\Announcement;
use App\Services\Alerts\Alerts;
use App\Services\Announcements\Banners;
use App\Services\Rooms\Zone;
use Livewire\Component;

/** The notices under the header. Refreshes itself every minute, so a new one appears without anybody reloading. */
class Banner extends Component
{
    public function dismiss(int $id, Banners $banners): void
    {
        $user = auth()->user();
        abort_unless($user, 401);
        $banners->dismiss($user, Announcement::live()->findOrFail($id));
    }

    /** "Not now": a notice from another app comes back tomorrow, until that app says it is done. */
    public function dismissAlert(int $id, Alerts $alerts): void
    {
        $user = auth()->user();
        abort_unless($user, 401);
        $alerts->dismissForToday($user, $id);
    }

    public function render(Banners $banners, Alerts $alerts)
    {
        $user = auth()->user();
        $all = $user ? $banners->for($user) : collect();

        return view('livewire.announcements.banner', [
            'alerts' => $user ? $alerts->bannersFor($user) : collect(), 'today' => Zone::now()->format('Y-m-d'),
            'shown' => $all->take(Banners::MAX), 'more' => max(0, $all->count() - Banners::MAX),
        ]);
    }
}
