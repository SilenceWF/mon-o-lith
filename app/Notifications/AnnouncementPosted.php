<?php

namespace App\Notifications;

use App\Models\Announcement;
use Illuminate\Notifications\Notification;

/** A notice that asked to be announced by the bell (and the phones) has started. */
class AnnouncementPosted extends Notification
{
    public function __construct(public Announcement $announcement) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;
        $title = $this->announcement->title;

        return [
            'kind' => 'announcement',
            'title' => (string) ($title[$locale] ?? $title[setting('default_locale', config('app.locale'))] ?? reset($title)),
            'body' => (string) (($this->announcement->body[$locale] ?? null) ?: __('announcements.bell.body', [], $locale)),
            'url' => Announcement::safeUrl($this->announcement->link_url) && str_starts_with((string) $this->announcement->link_url, '/') ? $this->announcement->link_url : route('home', [], false),
            'announcement_id' => $this->announcement->id,
        ];
    }
}
