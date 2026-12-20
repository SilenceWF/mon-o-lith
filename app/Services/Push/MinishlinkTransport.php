<?php

namespace App\Services\Push;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** Web Push for real, through minishlink/web-push (VAPID, aes128gcm encryption). */
class MinishlinkTransport implements PushTransport
{
    public function __construct(private Vapid $vapid) {}

    public function deliver(iterable $subscriptions, string $payload): array
    {
        $keys = $this->vapid->keys();
        $webPush = new WebPush(['VAPID' => ['subject' => $this->vapid->subject(), 'publicKey' => $keys['publicKey'], 'privateKey' => $keys['privateKey']]], ['TTL' => 3600 * 12, 'urgency' => 'normal'], 10);

        $byEndpoint = [];
        foreach ($subscriptions as $s) {
            $byEndpoint[$s->endpoint] = $s->id;
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $s->endpoint, 'publicKey' => $s->p256dh, 'authToken' => $s->auth_key, 'contentEncoding' => $s->content_encoding ?: 'aes128gcm',
            ]), $payload);
        }

        $result = [];
        foreach ($webPush->flush() as $report) {
            $id = $byEndpoint[$report->getEndpoint()] ?? null;
            if ($id !== null) {
                $result[$id] = $report->isSuccess() ? 'ok' : ($report->isSubscriptionExpired() ? 'gone' : 'failed');
            }
        }

        return $result;
    }
}
