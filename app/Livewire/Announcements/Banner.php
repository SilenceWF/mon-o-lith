<?php

namespace App\Livewire\Announcements;

use App\Models\Announcement;
use App\Services\Announcements\Banners;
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

    public function render(Banners $banners)
    {
        $user = auth()->user();
        $all = $user ? $banners->for($user) : collect();

        return view('livewire.announcements.banner', ['shown' => $all->take(Banners::MAX), 'more' => max(0, $all->count() - Banners::MAX)]);
    }
}
