<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Push\Push;
use Illuminate\Notifications\Events\NotificationSent;

/** Whatever lands in someone's bell is also pushed to the devices they have switched notifications on for. */
class PushNotification
{
    public function __construct(private Push $push) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User || ! method_exists($event->notification, 'toArray')) {
            return;
        }
        $data = $event->notification->toArray($event->notifiable);
        if (empty($data['title'])) {
            return;
        }
        $extra = method_exists($event->notification, 'toPush') ? (array) $event->notification->toPush($event->notifiable) : [];
        $this->push->send($event->notifiable, [
            'title' => (string) $data['title'], 'body' => $data['body'] ?? null, 'url' => $data['url'] ?? null,
            'tag' => ($data['kind'] ?? 'hub').'-'.($event->response->id ?? uniqid()), 'actions' => $extra['actions'] ?? [],
        ]);
    }
}
