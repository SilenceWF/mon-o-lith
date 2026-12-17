<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class Entra extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->can('directory.sync'), 403);

        return view('livewire.admin.entra')->title(__('admin.nav.entra'));
    }
}
