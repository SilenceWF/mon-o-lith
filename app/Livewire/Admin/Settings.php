<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class Settings extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->can('settings.manage'), 403);

        return view('livewire.admin.settings')->title(__('admin.nav.settings'));
    }
}
