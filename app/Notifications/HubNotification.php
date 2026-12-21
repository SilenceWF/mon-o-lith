<?php

namespace App\Notifications;

use App\Notifications\Channels\PushChannel;
use App\Services\Notifications\Preferences;
use Illuminate\Notifications\Notification;

/**
 * Base of what the Hub tells people. A notification names its kind (see App\Services\Notifications\Kinds); how it is delivered
 * (bell, phone, email) is the person's own choice, see App\Services\Notifications\Preferences.
 *
 * A notification shows in the bell from toArray(), reaches phones from the same text (and toPush() for buttons).
 */
abstract class HubNotification extends Notification
{
    /** One of the keys of Kinds::all(). */
    public const KIND = '';

    /** @return array<int, string|class-string> */
    public function via(object $notifiable): array
    {
        return array_map(fn (string $c) => $c === 'push' ? PushChannel::class : $c, app(Preferences::class)->channels($notifiable, static::KIND));
    }
}
