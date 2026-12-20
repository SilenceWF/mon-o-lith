<?php

namespace App\Console\Commands;

use App\Services\Privacy\Anonymiser;
use Illuminate\Console\Command;

/** People who left (deactivated) are made anonymous after the retention period (default 12 months; 0 switches it off). */
class AnonymiseLeavers extends Command
{
    protected $signature = 'privacy:anonymise-leavers';

    protected $description = 'Anonymise people who have been deactivated for longer than the retention period (runs daily from the scheduler)';

    public function handle(Anonymiser $anonymiser): int
    {
        $this->info('Anonymised '.$anonymiser->anonymiseLeavers().' person(s).');

        return self::SUCCESS;
    }
}
