<?php

namespace App\Console\Commands;

use App\Services\Alerts\Alerts;
use App\Services\Onboarding\Onboardings;
use App\Support\Privacy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deletes what the Hub itself collects once it is older than the retention period (Administration → Privacy and data). */
class PrivacyPrune extends Command
{
    protected $signature = 'privacy:prune';

    protected $description = 'Delete old notifications, announcements and unused notification devices (runs daily from the scheduler)';

    public function handle(Privacy $privacy): int
    {
        $notifications = DB::table('notifications')->where('created_at', '<', now()->subDays($privacy->value('notifications')))->delete();
        $cutoff = now()->subDays($privacy->value('devices'));
        $devices = DB::table('push_subscriptions')->where('updated_at', '<', $cutoff)->where(fn ($q) => $q->whereNull('last_used_at')->orWhere('last_used_at', '<', $cutoff))->delete();
        // An announcement that ended long ago is not needed any more (and takes with it who closed it).
        $announcements = DB::table('announcements')->whereNotNull('ends_at')->where('ends_at', '<', now()->subDays($privacy->value('notifications')))->delete();
        $checklists = app(Onboardings::class)->purge();
        $notices = app(Alerts::class)->purge();
        $this->info("Deleted $notifications notification(s), $devices unused device(s), $announcements old announcement(s) and $checklists old new-starter checklist(s) and $notices stale notice(s) from other apps.");

        return self::SUCCESS;
    }
}
