<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Services\Rooms\Zone;
use App\Support\MailStatus;
use Carbon\CarbonImmutable;

/**
 * Which of the ways in {@see Kinds} each person wants for each kind of notice, and when their phone may buzz.
 *
 * Kept in the person's own preferences (users.preferences.notify), and only what differs from the starting point: the catalogue,
 * adjusted by the company's pack (`notifications.defaults`). Nothing here can make a person miss something: a notice that is not
 * pushed (quiet hours, paused, no device) is in the bell, and essential kinds are always in the bell.
 */
class Preferences
{
    /** The company's starting points from the pack, by kind and channel. @return array<string, array<string, bool>> */
    private function company(): array
    {
        return (array) setting('notifications.defaults', []);
    }

    /** What this channel starts as for this kind, before the person changes anything. */
    public function defaultFor(string $kind, string $channel): bool
    {
        if (! Kinds::offers($kind, $channel)) {
            return false;
        }
        $company = $this->company()[$kind][$channel] ?? null;

        return (bool) (is_bool($company) ? $company : (Kinds::get($kind)[$channel] ?? false));
    }

    public function wants(User $user, string $kind, string $channel): bool
    {
        if (! Kinds::offers($kind, $channel)) {
            return false;
        }
        if ($channel === Kinds::BELL && Kinds::get($kind)['essential']) {
            return true;
        }
        $own = $user->pref("notify.kinds.$kind.$channel");

        return is_bool($own) ? $own : $this->defaultFor($kind, $channel);
    }

    /**
     * The Laravel channels to use for one notice to one person: database (the bell), push, mail.
     *
     * @return string[]
     */
    public function channels(User $user, string $kind): array
    {
        $bell = $this->wants($user, $kind, Kinds::BELL);
        $push = $this->wants($user, $kind, Kinds::PUSH);
        $mail = $this->wants($user, $kind, Kinds::MAIL) && filled($user->email) && app(MailStatus::class)->canSend();

        if ($push && ! $this->mayPushNow($user)) {
            $push = false;
            $bell = true; // quiet hours delay nothing: it waits in the bell
        }

        return array_keys(array_filter(['database' => $bell, 'push' => $push, 'mail' => $mail])); // none: the person chose silence for an optional kind
    }

    public function set(User $user, string $kind, string $channel, bool $on): void
    {
        if (! Kinds::has($kind) || ! Kinds::offers($kind, $channel) || ($channel === Kinds::BELL && Kinds::get($kind)['essential'])) {
            return;
        }
        // Only what differs from the starting point is stored.
        $user->setPref("notify.kinds.$kind.$channel", $on === $this->defaultFor($kind, $channel) ? null : $on);
        $this->tidy($user);
    }

    public function reset(User $user): void
    {
        $user->setPref('notify', null);
    }

    // ── Quiet hours and pausing ───────────────────────────────────────────────────────────

    /** @return array{from: string, to: string}|null */
    public function quiet(User $user): ?array
    {
        $q = $user->pref('notify.quiet');

        return is_array($q) && $this->validTime($q['from'] ?? null) && $this->validTime($q['to'] ?? null) && $q['from'] !== $q['to'] ? ['from' => $q['from'], 'to' => $q['to']] : null;
    }

    public function setQuiet(User $user, ?string $from, ?string $to): void
    {
        $ok = $this->validTime($from) && $this->validTime($to) && $from !== $to;
        $user->setPref('notify.quiet', $ok ? ['from' => $from, 'to' => $to] : null);
        $this->tidy($user);
    }

    public function pausedUntil(User $user): ?CarbonImmutable
    {
        $at = $user->pref('notify.pause_until');
        $when = is_string($at) ? CarbonImmutable::make($at) : null;

        return $when && $when->isFuture() ? $when : null;
    }

    /** "1h" | "morning" (the next 07:00) | null: stop pausing. */
    public function pause(User $user, ?string $for): void
    {
        $until = match ($for) {
            '1h' => now()->addHour(),
            '4h' => now()->addHours(4),
            'morning' => $this->nextMorning(),
            default => null,
        };
        $user->setPref('notify.pause_until', $until?->utc()->toIso8601String());
        $this->tidy($user);
    }

    /** May a phone buzz right now: not paused, and not inside the person's quiet hours (in the company's time zone). */
    public function mayPushNow(User $user): bool
    {
        if ($this->pausedUntil($user)) {
            return false;
        }
        $quiet = $this->quiet($user);
        if (! $quiet) {
            return true;
        }
        $now = Zone::now()->format('H:i');

        return ! ($quiet['from'] < $quiet['to'] ? ($now >= $quiet['from'] && $now < $quiet['to']) : ($now >= $quiet['from'] || $now < $quiet['to']));
    }

    private function nextMorning(): CarbonImmutable
    {
        $morning = CarbonImmutable::now(Zone::tz())->setTime(7, 0);

        return ($morning->isPast() ? $morning->addDay() : $morning)->utc();
    }

    private function validTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    /** Leave nothing behind when everything is back to the starting point. */
    private function tidy(User $user): void
    {
        $notify = (array) $user->pref('notify', []);
        $kinds = array_filter(array_map(fn ($k) => array_filter((array) $k, fn ($v) => $v !== null), (array) ($notify['kinds'] ?? [])));
        $clean = array_filter(['kinds' => $kinds, 'quiet' => $notify['quiet'] ?? null, 'pause_until' => $notify['pause_until'] ?? null, 'digest' => $notify['digest'] ?? null]);
        $user->setPref('notify', $clean ?: null);
    }
}
