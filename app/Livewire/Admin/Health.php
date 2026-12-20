<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Services\Health\SchedulerHealth;
use App\Support\SystemCheck;
use Livewire\Component;

/** Is the Hub in order? The scheduler (and each job it runs), then what the server provides. For the IT department. */
class Health extends Component
{
    use AuthorizesAdmin;

    public function render(SchedulerHealth $scheduler, SystemCheck $system)
    {
        $this->allow('settings.manage');

        return view('livewire.admin.health', [
            'status' => $scheduler->status(), 'overall' => $scheduler->overall(), 'beat' => $scheduler->lastBeat(),
            'tasks' => $scheduler->tasks(), 'checks' => $system->report(), 'monitoring' => filled(config('portal.health.token')),
        ])->title(__('admin.health.title'));
    }
}
