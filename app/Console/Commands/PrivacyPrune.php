<?php

namespace App\Console\Commands;

use App\Support\Privacy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deletes what the Hub itself collects once it is older than the retention period (Administration → Privacy and data). */
class PrivacyPrune extends Command
{
    protected $signature = 'privacy:prune';

    protected $description = 'Delete old notifications and unused notification devices (runs daily from the scheduler)';

    public function handle(Privacy $privacy): int
    {
        $notifications = DB::table('notifications')->where('created_at', '<', now()->subDays($privacy->value('notifications')))->delete();
        $cutoff = now()->subDays($privacy->value('devices'));
        $devices = DB::table('push_subscriptions')->where('updated_at', '<', $cutoff)->where(fn ($q) => $q->whereNull('last_used_at')->orWhere('last_used_at', '<', $cutoff))->delete();
        $this->info("Deleted $notifications notification(s) and $devices unused device(s).");

        return self::SUCCESS;
    }
}
