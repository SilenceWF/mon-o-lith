<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class Apps extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->can('apps.manage'), 403);

        return view('livewire.admin.apps')->title(__('admin.nav.apps'));
    }
}
