<?php

namespace App\Console\Commands;

use App\Services\Notifications\Digest;
use Illuminate\Console\Command;

/** Sends the daily email summaries that are due (each person picks the hour; see Notification settings). */
class SendDigests extends Command
{
    protected $signature = 'notifications:digest';

    protected $description = 'Send the daily email summaries that are due';

    public function handle(Digest $digest): int
    {
        $this->info('Sent '.$digest->run().' summar(ies).');

        return self::SUCCESS;
    }
}
