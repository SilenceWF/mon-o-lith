<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Notifications\AnnouncementPosted;
use App\Services\Announcements\Banners;
use Illuminate\Console\Command;

/** Every minute: announcements that asked for the bell (and phones) tell their people once, when they start. */
class PublishAnnouncements extends Command
{
    protected $signature = 'announcements:publish';

    protected $description = 'Send the bell and phone notification of announcements that have started (runs every minute from the scheduler)';

    public function handle(Banners $banners): int
    {
        $sent = 0;
        Announcement::live()->where('notify', true)->whereNull('notified_at')->with('departments:id')->each(function (Announcement $a) use ($banners, &$sent) {
            // Marked first: a failure half way must not tell the same people twice on the next minute.
            $a->forceFill(['notified_at' => now()])->save();
            foreach ($banners->audience($a)->chunk(200) as $chunk) {
                foreach ($chunk as $user) {
                    $user->notify(new AnnouncementPosted($a));
                    $sent++;
                }
            }
        });
        if ($sent > 0) {
            $this->info("Told $sent people.");
        }

        return self::SUCCESS;
    }
}
