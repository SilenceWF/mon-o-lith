<?php

namespace App\Modules\Visitors;

use App\Models\Visitor;
use App\Services\Rooms\Zone;
use App\Support\Privacy;
use Illuminate\Console\Command;

/** Visitors' names, companies and plates are personal data: they are not kept for ever (see App\Support\Privacy, default 90 days). Emails go sooner. */
class PurgeVisitorsCommand extends Command
{
    protected $signature = 'visitors:purge';

    protected $description = 'Delete visitor records older than the retention period (runs daily from the scheduler)';

    public function handle(): int
    {
        $days = app(Privacy::class)->value('visitors');
        $count = Visitor::where('expected_on', '<', now()->subDays($days)->format('Y-m-d'))->delete();
        // The email address was only needed to send the invitation: gone once the day of the visit has passed.
        $emails = Visitor::whereNotNull('email')->where('expected_on', '<', Zone::now()->format('Y-m-d'))->update(['email' => null]);
        $this->info("Deleted $count visitor record(s) older than $days days, removed $emails email address(es) of past visits.");

        return self::SUCCESS;
    }
}
