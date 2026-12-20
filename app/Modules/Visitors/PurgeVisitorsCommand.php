<?php

namespace App\Modules\Visitors;

use App\Models\Visitor;
use App\Support\Privacy;
use Illuminate\Console\Command;

/** Visitors' names, companies and plates are personal data: they are not kept for ever (portal.visitors.retention_days, default 90). */
class PurgeVisitorsCommand extends Command
{
    protected $signature = 'visitors:purge';

    protected $description = 'Delete visitor records older than the retention period (runs daily from the scheduler)';

    public function handle(): int
    {
        $days = app(Privacy::class)->value('visitors');
        $count = Visitor::where('expected_on', '<', now()->subDays($days)->format('Y-m-d'))->delete();
        $this->info("Deleted $count visitor record(s) older than $days days.");

        return self::SUCCESS;
    }
}
