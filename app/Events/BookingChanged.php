<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A booking was created, changed, cancelled or decided. Carries no titles or names: it only says which room and
 * which stretch of time to look at again. (Broadcasting it to open pages is a later step; pages poll for now.)
 */
class BookingChanged
{
    use Dispatchable;

    public function __construct(public int $roomId, public string $action, public ?string $fromUtc = null, public ?string $toUtc = null) {}
}
