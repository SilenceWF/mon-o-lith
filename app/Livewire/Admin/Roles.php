<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class Roles extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->can('roles.manage'), 403);

        return view('livewire.admin.roles')->title(__('admin.nav.roles'));
    }
}
