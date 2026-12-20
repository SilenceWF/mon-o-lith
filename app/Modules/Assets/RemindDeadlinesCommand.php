<?php

namespace App\Modules\Assets;

use App\Services\Assets\Deadlines;
use Illuminate\Console\Command;

class RemindDeadlinesCommand extends Command
{
    protected $signature = 'assets:remind-deadlines';

    protected $description = 'Tell the people who look after equipment and vehicles about insurance, inspections and services that are coming up or overdue';

    public function handle(Deadlines $deadlines): int
    {
        $this->info('Sent '.$deadlines->remind().' notification(s).');

        return self::SUCCESS;
    }
}
