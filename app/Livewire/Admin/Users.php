<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class Users extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->can('users.view'), 403);

        return view('livewire.admin.users')->title(__('admin.nav.users'));
    }
}
