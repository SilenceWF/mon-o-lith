<?php

namespace App\Services\Push;

use App\Models\PushSubscription;

/** Whatever actually hands a message to the browsers' push services (swapped for a fake in tests). */
interface PushTransport
{
    /**
     * @param  iterable<PushSubscription>  $subscriptions
     * @return array<int, 'ok'|'gone'|'failed'> subscription id => what happened ("gone": the device unsubscribed, forget it)
     */
    public function deliver(iterable $subscriptions, string $payload): array;
}
