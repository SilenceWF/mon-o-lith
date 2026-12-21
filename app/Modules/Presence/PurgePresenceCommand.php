<?php

namespace App\Modules\Presence;

use App\Services\Presence\Presence;
use Illuminate\Console\Command;

/** Where somebody said they worked is only useful on the day. The night after, it is deleted: there is no history. */
class PurgePresenceCommand extends Command
{
    protected $signature = 'presence:purge';

    protected $description = 'Delete "where I work" entries for days that have passed (runs daily from the scheduler)';

    public function handle(Presence $presence): int
    {
        $this->info('Deleted '.$presence->purge().' entr(ies) for days that have passed.');

        return self::SUCCESS;
    }
}
