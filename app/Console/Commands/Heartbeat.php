<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Does nothing, every minute: its run is the proof that the scheduler works (Administration → Health looks at it). */
class Heartbeat extends Command
{
    protected $signature = 'hub:heartbeat';

    protected $description = 'Prove that the scheduler is running (runs every minute from the scheduler)';

    public function handle(): int
    {
        return self::SUCCESS;
    }
}
