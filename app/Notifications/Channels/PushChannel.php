<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Push\Push;
use Illuminate\Notifications\Notification;

/** The phone or computer of the person, even when the Hub is closed: the same text as the bell, on the devices they switched on. */
class PushChannel
{
    public function __construct(private Push $push) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toArray')) {
            return;
        }
        $data = $notification->toArray($notifiable);
        if (empty($data['title'])) {
            return;
        }
        $extra = method_exists($notification, 'toPush') ? (array) $notification->toPush($notifiable) : [];
        $this->push->send($notifiable, [
            'title' => (string) $data['title'], 'body' => $data['body'] ?? null, 'url' => $data['url'] ?? null,
            'tag' => ($data['kind'] ?? 'hub').'-'.($notification->id ?? uniqid()), 'actions' => $extra['actions'] ?? [],
        ]);
    }
}
