<?php

namespace App\Livewire\Admin;

use App\Models\EntraCandidate;
use App\Models\User;
use App\Support\AdminSections;
use Livewire\Component;

/** Overview of the administration: the sections this person may open, with a few live numbers. */
class Home extends Component
{
    public function render()
    {
        $user = auth()->user();
        $sections = AdminSections::for($user);
        abort_if($sections === [], 403);

        return view('livewire.admin.home', [
            'sections' => $sections,
            'counts' => [
                'users' => User::where('is_active', true)->count(),
                'entra' => $user->can('directory.sync') ? EntraCandidate::pending()->count() : null,
            ],
        ])->title(__('ui.nav.admin'));
    }
}
