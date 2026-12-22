<?php

namespace App\Services\Notifications;

use App\Mail\DigestMail;
use App\Models\User;
use App\Services\Alerts\Alerts;
use App\Services\Rooms\Zone;
use App\Support\MailStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The optional daily summary by email: what arrived in the bell since the last one and has not been read, and what another app says
 * still waits. Off until a person switches it on; it says nothing when there is nothing to say.
 */
class Digest
{
    public const DEFAULT_HOUR = 8;

    public const HOURS = [6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20];

    public const MAX_ITEMS = 20;

    public function __construct(private MailStatus $mail, private Alerts $alerts) {}

    /** @return array{on: bool, hour: int, weekdays: bool} */
    public function settings(User $user): array
    {
        $saved = (array) $user->pref('notify.digest', []);
        $hour = (int) ($saved['hour'] ?? self::DEFAULT_HOUR);

        return [
            'on' => (bool) ($saved['on'] ?? false), 'hour' => in_array($hour, self::HOURS, true) ? $hour : self::DEFAULT_HOUR,
            'weekdays' => (bool) ($saved['weekdays'] ?? true),
        ];
    }

    public function save(User $user, bool $on, int $hour, bool $weekdays): void
    {
        $user->setPref('notify.digest', $on ? ['on' => true, 'hour' => in_array($hour, self::HOURS, true) ? $hour : self::DEFAULT_HOUR, 'weekdays' => $weekdays] : null);
        if ($on && $user->pref('digest_state.since') === null) {
            $user->setPref('digest_state.since', now()->toIso8601String()); // the first one is about what comes from now on
        }
    }

    /** Is today's summary still to be sent, and is it time? */
    public function isDue(User $user, ?CarbonImmutable $now = null): bool
    {
        $now ??= Zone::now();
        $s = $this->settings($user);

        return $s['on'] && $now->hour >= $s['hour'] && (! $s['weekdays'] || $now->isWeekday()) && $user->pref('digest_state.sent_on') !== $now->format('Y-m-d');
    }

    /** @return array{notices: array<int, array{title: string, body: ?string, url: ?string}>, waiting: array<int, array{title: string, detail: string, url: ?string}>, more: int} */
    public function contents(User $user): array
    {
        $since = $user->pref('digest_state.since');
        $from = $since ? CarbonImmutable::parse($since) : now()->toImmutable()->subDay();
        $query = $user->unreadNotifications()->where('created_at', '>', $from);
        $total = (clone $query)->count();
        $notices = $query->latest()->limit(self::MAX_ITEMS)->get()
            ->map(fn ($n) => ['title' => (string) ($n->data['title'] ?? ''), 'body' => $n->data['body'] ?? null, 'url' => $this->absolute($n->data['url'] ?? null)])
            ->filter(fn (array $n) => $n['title'] !== '')->values()->all();
        $waiting = $this->alerts->openFor($user)->map(fn ($a) => [
            'title' => $a->heading(),
            'detail' => $a->app->name.($a->due_on ? ' · '.__('integrations.banner.due', ['date' => $a->due_on->format('d/m/Y')]) : ''),
            'url' => $a->url,
        ])->values()->all();

        return ['notices' => $notices, 'waiting' => $waiting, 'more' => max(0, $total - count($notices))];
    }

    /** Send today's summary. False when there was nothing to say (the day still counts as done). */
    public function send(User $user): bool
    {
        $previous = app()->getLocale();
        app()->setLocale($user->preferredLocale());
        try {
            $contents = $this->contents($user);
        } finally {
            app()->setLocale($previous);
        }
        $sent = false;
        if ($contents['notices'] !== [] || $contents['waiting'] !== []) {
            Mail::to($user->email)->send(new DigestMail($user, $contents));
            $sent = true;
        }
        $user->setPref('digest_state', ['sent_on' => Zone::now()->format('Y-m-d'), 'since' => now()->toIso8601String()]);

        return $sent;
    }

    /** @return int how many summaries were sent */
    public function run(): int
    {
        if (! $this->mail->canSend()) {
            return 0;
        }
        $sent = 0;
        $now = Zone::now();
        User::where('is_active', true)->whereNull('anonymised_at')->whereNotNull('email')->where('preferences->notify->digest->on', true)->orderBy('id')
            ->chunkById(200, function ($people) use (&$sent, $now) {
                foreach ($people as $user) {
                    if (! $this->isDue($user, $now)) {
                        continue;
                    }
                    try {
                        $sent += $this->send($user) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e); // tried again next hour
                    }
                }
            });

        return $sent;
    }

    private function absolute(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        return str_starts_with($url, '/') ? url($url) : $url;
    }
}
