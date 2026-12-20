<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Str;
use Minishlink\WebPush\WebPush;
use Throwable;

/** Notifications on people's phones and desktops, even when the Hub is not open. */
class Push
{
    public const MAX_PER_USER = 10;

    public function __construct(private PushTransport $transport, private Vapid $vapid) {}

    /** Is it switched on for this Hub, and can browsers reach it securely (push only works over HTTPS, or on localhost)? */
    public function available(): bool
    {
        if (! config('portal.push.enabled') || ! $this->libraryInstalled()) {
            return false;
        }
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') || str_contains($url, '://localhost') || str_contains($url, '://127.0.0.1');
    }

    /** Is the push library there? (It comes with `composer install`; a Hub updated without it must still work.) */
    public function libraryInstalled(): bool
    {
        return class_exists(WebPush::class) && class_exists(\Minishlink\WebPush\VAPID::class);
    }

    public function publicKey(): string
    {
        return $this->vapid->publicKey();
    }

    /** The key a browser needs to subscribe, or null when there is none: a page never fails because push cannot start. */
    public function browserKey(): ?string
    {
        try {
            return $this->available() ? $this->vapid->publicKey() : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Only the browsers' own push services may be called: a subscription must not turn the Hub into a way to reach internal addresses. */
    public function acceptsEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach ((array) config('portal.push.hosts', []) as $suffix) {
            $suffix = strtolower(ltrim((string) $suffix, '.'));
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }

    /** Remember a device for this person (the same device signing in as someone else moves to them). */
    public function subscribe(User $user, string $endpoint, string $p256dh, string $auth, ?string $encoding = null, ?string $userAgent = null): PushSubscription
    {
        $sub = PushSubscription::updateOrCreate(['endpoint_hash' => hash('sha256', $endpoint)], [
            'user_id' => $user->id, 'endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth_key' => $auth,
            'content_encoding' => in_array($encoding, ['aes128gcm', 'aesgcm'], true) ? $encoding : 'aes128gcm',
            'user_agent' => $userAgent ? Str::limit($userAgent, 290, '') : null,
        ]);
        $sub->touch(); // a device that keeps checking in is in use; the ones that do not are deleted after a while (privacy:prune)

        // A person keeps at most a handful of devices: the oldest go first.
        $extra = PushSubscription::where('user_id', $user->id)->orderByDesc('updated_at')->orderByDesc('id')->pluck('id')->slice(self::MAX_PER_USER);
        if ($extra->isNotEmpty()) {
            PushSubscription::whereIn('id', $extra)->delete();
        }

        return $sub;
    }

    public function unsubscribe(User $user, string $endpoint): void
    {
        PushSubscription::where('user_id', $user->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    public function has(User $user): bool
    {
        return PushSubscription::where('user_id', $user->id)->exists();
    }

    /**
     * Tell all of a person's devices. Devices that have gone away are forgotten.
     *
     * @param  array{title: string, body?: ?string, url?: ?string, tag?: ?string}  $message
     * @return int how many devices were reached
     */
    public function send(User $user, array $message): int
    {
        if (! $this->available()) {
            return 0;
        }
        $subscriptions = PushSubscription::where('user_id', $user->id)->get();
        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $payload = json_encode([
            'title' => Str::limit((string) $message['title'], 120),
            'body' => isset($message['body']) ? Str::limit((string) $message['body'], 240) : null,
            'url' => $this->localUrl($message['url'] ?? null),
            'tag' => $message['tag'] ?? null,
            'actions' => $this->actions((array) ($message['actions'] ?? [])),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $results = $this->transport->deliver($subscriptions, (string) $payload);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }

        $gone = collect($results)->filter(fn ($r) => $r === 'gone')->keys();
        if ($gone->isNotEmpty()) {
            PushSubscription::whereIn('id', $gone)->delete();
        }
        $ok = collect($results)->filter(fn ($r) => $r === 'ok')->keys();
        if ($ok->isNotEmpty()) {
            PushSubscription::whereIn('id', $ok)->update(['last_used_at' => now()]);
        }

        return $ok->count();
    }

    /**
     * The buttons on a notification: at most two, each with a short name and a link on this Hub (a path, never another site).
     *
     * @return array<int, array{action: string, title: string, url: string}>
     */
    private function actions(array $actions): array
    {
        $clean = [];
        foreach (array_slice($actions, 0, 2) as $a) {
            $url = (string) ($a['url'] ?? '');
            if (preg_match('/^[a-z]{2,12}$/', (string) ($a['action'] ?? '')) && str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\')) {
                $clean[] = ['action' => $a['action'], 'title' => Str::limit((string) ($a['title'] ?? $a['action']), 30, ''), 'url' => $url];
            }
        }

        return $clean;
    }

    /** Notifications may only open pages of this Hub. */
    private function localUrl(?string $url): string
    {
        if ($url === null || $url === '') {
            return '/';
        }
        $path = parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && strcasecmp((string) $host, (string) parse_url((string) config('app.url'), PHP_URL_HOST)) !== 0) {
            return '/';
        }
        $query = parse_url($url, PHP_URL_QUERY);

        return str_starts_with((string) $path, '/') ? $path.($query ? '?'.$query : '') : '/';
    }
}
