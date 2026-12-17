<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A booking was created, changed, cancelled or decided. Carries no titles or names: it only says which room and
 * which stretch of time to look at again.
 *
 * With HUB_LIVE=reverb it is also pushed to open pages (public channel "rooms", event "booking.changed"); the pages
 * then ask the server for what they may see. Sent at once (no queue worker needed). Otherwise pages poll.
 */
class BookingChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public int $roomId, public string $action, public ?string $fromUtc = null, public ?string $toUtc = null) {}

    public function broadcastWhen(): bool
    {
        return live_pushed();
    }

    public function broadcastOn(): array
    {
        return [new Channel('rooms')];
    }

    public function broadcastAs(): string
    {
        return 'booking.changed';
    }

    public function broadcastWith(): array
    {
        return ['room' => $this->roomId, 'action' => $this->action, 'from' => $this->fromUtc, 'to' => $this->toUtc];
    }
}
