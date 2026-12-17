<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class Departments extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->can('departments.manage'), 403);

        return view('livewire.admin.departments')->title(__('admin.nav.departments'));
    }
}
