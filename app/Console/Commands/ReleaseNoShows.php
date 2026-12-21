<?php

namespace App\Console\Commands;

use App\Services\Rooms\CheckIns;
use Illuminate\Console\Command;

/** Every minute: remind whoever has not checked in yet, and release the bookings whose grace period has run out. */
class ReleaseNoShows extends Command
{
    protected $signature = 'rooms:release-no-shows';

    protected $description = 'Remind people to check in to their room, and release bookings nobody checked in to (runs every minute from the scheduler)';

    public function handle(CheckIns $checkIns): int
    {
        $result = $checkIns->runDue();
        if ($result['reminded'] + $result['released'] > 0) {
            $this->info("Reminded {$result['reminded']}, released {$result['released']}.");
        }

        return self::SUCCESS;
    }
}
