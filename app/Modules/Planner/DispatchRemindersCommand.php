<?php

namespace App\Modules\Planner;

use App\Services\Planner\Reminders;
use Illuminate\Console\Command;

class DispatchRemindersCommand extends Command
{
    protected $signature = 'reminders:dispatch';

    protected $description = 'Deliver the reminders that have come due (runs every minute from the scheduler)';

    public function handle(Reminders $reminders): int
    {
        $this->info('Delivered '.$reminders->dispatchDue().' reminder(s).');

        return self::SUCCESS;
    }
}
