<?php

namespace App\Livewire;

use Livewire\Component;

/** The bell in the top bar: the signed-in person's notifications (for now: reminders that came due). */
class Notifications extends Component
{
    public function markRead(string $id): void
    {
        auth()->user()?->unreadNotifications()->whereKey($id)->first()?->markAsRead();
    }

    public function markAllRead(): void
    {
        auth()->user()?->unreadNotifications()->update(['read_at' => now()]);
    }

    /** Open what a notification is about (a path on this site) and mark it read. */
    public function open(string $id)
    {
        $notification = auth()->user()?->notifications()->whereKey($id)->first();
        if (! $notification) {
            return null;
        }
        $notification->markAsRead();
        $url = (string) ($notification->data['url'] ?? '');

        if (($notification->data['kind'] ?? '') === 'app_alert' && preg_match('~^https?://~i', $url)) {
            return $this->redirect($url); // the other app, at the address it signed for
        }

        return preg_match('~^/(?!/)~', $url) ? $this->redirect($url, navigate: true) : null;
    }

    public function render()
    {
        $me = auth()->user();
        if (! $me) {
            return '<div></div>';
        }

        return view('livewire.notifications', [
            'unread' => $me->unreadNotifications()->count(),
            'items' => $me->notifications()->latest()->limit(12)->get(),
        ]);
    }
}
