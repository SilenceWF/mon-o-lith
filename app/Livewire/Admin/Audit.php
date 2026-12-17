<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class Audit extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->can('audit.view'), 403);

        return view('livewire.admin.audit')->title(__('admin.nav.audit'));
    }
}
