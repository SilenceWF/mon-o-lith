<?php

namespace App\Services\Alerts;

use App\Models\AppAlert;
use App\Models\ConnectedApp;
use App\Models\User;
use App\Notifications\AppAlertRaised;
use App\Services\Audit;
use App\Services\Rooms\Zone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Notices from the company's other apps ("your security training is due by 15 January"), sent to the Hub by those apps.
 *
 * The Hub keeps as little as possible: who, a title, maybe a date and a link, and nothing about results or answers. The notice goes
 * when the other app says so, or {@see self::TTL_DAYS} days after it was last confirmed, and there is no history. Each app signs its
 * calls with its own secret (see {@see self::signature()}); only a person sees their own notices.
 */
class Alerts
{
    public const TTL_DAYS = 14;

    public const MAX_PER_CALL = 5000;

    /** Calls older or newer than this are refused (a captured call cannot be replayed later). */
    public const CLOCK_SKEW = 300;

    private const UNKNOWN_CALL = 'integrations.unknown_call';

    // ── Connections ───────────────────────────────────────────────────────────────────

    /** @return array{0: ConnectedApp, 1: string} the connection and its secret, shown once */
    public function connect(string $name, string $key): array
    {
        $name = trim($name);
        $key = Str::slug($key !== '' ? $key : $name);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = __('integrations.errors.name');
        }
        if (! preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $key)) {
            $errors['key'] = __('integrations.errors.key');
        } elseif (ConnectedApp::where('key', $key)->exists()) {
            $errors['key'] = __('integrations.errors.key_taken');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $secret = $this->newSecret();
        $app = ConnectedApp::create(['key' => $key, 'name' => $name, 'secret' => Crypt::encryptString($secret)]);
        Audit::log('connected_app.added', $app, ['key' => $key]);

        return [$app, $secret];
    }

    public function rotate(ConnectedApp $app): string
    {
        $secret = $this->newSecret();
        $app->forceFill(['secret' => Crypt::encryptString($secret)])->save();
        $this->forgetRefusal($app);
        Audit::log('connected_app.secret_rotated', $app, ['key' => $app->key]);

        return $secret;
    }

    public function setEnabled(ConnectedApp $app, bool $enabled): void
    {
        $app->update(['enabled' => $enabled]);
        $this->forgetRefusal($app);
        Audit::log($enabled ? 'connected_app.enabled' : 'connected_app.disabled', $app, ['key' => $app->key]);
    }

    public function disconnect(ConnectedApp $app): void
    {
        $this->forgetNotifications($app->alerts()->get(['id', 'user_id']));
        $this->forgetRefusal($app);
        Audit::log('connected_app.removed', $app, ['key' => $app->key]);
        $app->delete();
    }

    private function newSecret(): string
    {
        return 'hub_'.Str::random(48);
    }

    // ── Signing ───────────────────────────────────────────────────────────────────────

    /** The signature of a call: HMAC-SHA256 over "<unix time>\n<raw body>" with the connection's secret. */
    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp."\n".$body, $secret);
    }

    /**
     * The app behind a signed call, or null. The caller learns nothing about why; the reason is kept for a week so that the
     * administrators' card can say it (refusal(), unknownCall()).
     */
    public function authenticate(?string $key, ?string $timestamp, ?string $signature, string $body): ?ConnectedApp
    {
        if (! $key || ! $signature || ! ctype_digit((string) $timestamp) || ! preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $key)) {
            return null;
        }
        $app = ConnectedApp::where('key', $key)->first();
        if (! $app) {
            Cache::put(self::UNKNOWN_CALL, ['key' => $key, 'at' => now()->toIso8601String()], now()->addDays(7));

            return null;
        }
        if (! $app->enabled) {
            return $this->refuse($app, 'disabled');
        }
        $off = abs(now()->timestamp - (int) $timestamp);
        if ($off > self::CLOCK_SKEW) {
            return $this->refuse($app, 'clock', intdiv($off, 60));
        }
        try {
            $secret = Crypt::decryptString($app->secret);
        } catch (Throwable $e) {
            report($e); // APP_KEY changed: give the app a new secret

            return $this->refuse($app, 'unreadable');
        }
        if (! hash_equals(self::signature($secret, (int) $timestamp, $body), $signature)) {
            return $this->refuse($app, 'secret');
        }
        $this->forgetRefusal($app);

        return $app;
    }

    /** Why the last call under this app's id was refused: {reason, at, minutes}, or null when the last one was fine. */
    public function refusal(ConnectedApp $app): ?array
    {
        return Cache::get(self::refusalKey($app->key));
    }

    /** The last call that used an id nothing here is connected as: {key, at}. */
    public function unknownCall(): ?array
    {
        $call = Cache::get(self::UNKNOWN_CALL);

        return $call && ! ConnectedApp::where('key', $call['key'])->exists() ? $call : null;
    }

    private function refuse(ConnectedApp $app, string $reason, int $minutes = 0): null
    {
        Cache::put(self::refusalKey($app->key), ['reason' => $reason, 'at' => now()->toIso8601String(), 'minutes' => $minutes], now()->addDays(7));

        return null;
    }

    private function forgetRefusal(ConnectedApp $app): void
    {
        Cache::forget(self::refusalKey($app->key));
    }

    private static function refusalKey(string $key): string
    {
        return 'integrations.refused.'.$key;
    }

    // ── Receiving ─────────────────────────────────────────────────────────────────────

    /**
     * Apply what an app sent. "replace": this is all it has now (whatever is not listed is over). "merge": add or change the listed
     * ones and end the ones under "remove".
     *
     * @param  array{mode: string, alerts: array<int, array<string, mixed>>, remove?: array<int, array<string, mixed>>}  $payload  already validated
     * @return array{received: int, matched: int, created: int, updated: int, removed: int, unknown: int}
     */
    public function receive(ConnectedApp $app, array $payload): array
    {
        if (! in_array($payload['mode'] ?? null, ['replace', 'merge'], true)) {
            throw new InvalidArgumentException('mode');
        }
        $alerts = array_values($payload['alerts'] ?? []);
        $remove = array_values($payload['remove'] ?? []);
        $people = $this->peopleByEmail(array_merge(array_column($alerts, 'email'), array_column($remove, 'email')));
        $result = ['received' => count($alerts), 'matched' => 0, 'created' => 0, 'updated' => 0, 'removed' => 0, 'unknown' => 0];
        $keep = [];
        $new = [];

        DB::transaction(function () use ($app, $payload, $alerts, $remove, $people, &$result, &$keep, &$new) {
            $existing = $app->alerts()->get()->keyBy(fn (AppAlert $a) => $a->user_id.'|'.$a->reference);
            foreach ($alerts as $item) {
                $user = $people[mb_strtolower(trim((string) $item['email']))] ?? null;
                if (! $user) {
                    $result['unknown']++;

                    continue;
                }
                $result['matched']++;
                $key = $user->id.'|'.$item['reference'];
                $keep[$key] = true;
                $fields = [
                    'title' => $this->titles($item['title']), 'url' => $item['url'] ?? null, 'due_on' => $item['due_on'] ?? null,
                    'expires_at' => now()->addDays(self::TTL_DAYS),
                ];
                if ($row = $existing->get($key)) {
                    $changed = $row->heading() !== loc($fields['title']) || $row->url !== $fields['url'] || $row->due_on?->format('Y-m-d') !== $fields['due_on'];
                    $row->fill($fields)->save();
                    $result['updated'] += $changed ? 1 : 0;
                } else {
                    $new[$key] = $app->alerts()->create($fields + ['user_id' => $user->id, 'reference' => $item['reference']])->setRelation('user', $user);
                    $result['created']++;
                }
            }

            $gone = $existing->filter(function (AppAlert $a) use ($payload, $keep, $remove, $people) {
                if (isset($keep[$a->user_id.'|'.$a->reference])) {
                    return false;
                }
                if ($payload['mode'] === 'replace') {
                    return true;
                }

                return collect($remove)->contains(fn (array $r) => ($people[mb_strtolower(trim((string) ($r['email'] ?? '')))] ?? null)?->id === $a->user_id && ($r['reference'] ?? null) === $a->reference);
            });
            if ($gone->isNotEmpty()) {
                $this->forgetNotifications($gone->values());
                AppAlert::whereIn('id', $gone->pluck('id'))->delete();
                $result['removed'] = $gone->count();
            }
        });

        // Tell people once about what is new (after the change is saved, so a failing phone service cannot undo it).
        foreach ($new as $alert) {
            try {
                $alert->user->notify(new AppAlertRaised($alert->setRelation('app', $app)));
            } catch (Throwable $e) {
                report($e);
            }
        }
        // Where the app lives, as its own links say (for the card). Kept when a call lists nothing.
        $link = collect($alerts)->pluck('url')->filter()->first();
        $address = $link ? parse_url($link, PHP_URL_SCHEME).'://'.parse_url($link, PHP_URL_HOST).(($port = parse_url($link, PHP_URL_PORT)) ? ':'.$port : '') : ($app->last_result['address'] ?? null);
        $app->forceFill(['last_synced_at' => now(), 'last_result' => $result + ['address' => $address]])->save();
        if ($result['created'] + $result['removed'] > 0) {
            Audit::log('integration.alerts_synced', $app, ['key' => $app->key, 'created' => $result['created'], 'removed' => $result['removed'], 'unknown' => $result['unknown']]);
        }

        return $result;
    }

    /** @return array<string, User> lower-cased email => active person */
    private function peopleByEmail(array $emails): array
    {
        $wanted = collect($emails)->map(fn ($e) => mb_strtolower(trim((string) $e)))->filter()->unique()->values();
        $found = [];
        foreach ($wanted->chunk(500) as $chunk) {
            foreach (User::where('is_active', true)->whereNull('anonymised_at')->whereIn(DB::raw('lower(email)'), $chunk->all())->get() as $user) {
                $found[mb_strtolower($user->email)] = $user;
            }
        }

        return $found;
    }

    /** One text means the company's language. @return array<string, string> */
    private function titles(mixed $title): array
    {
        if (is_array($title)) {
            return array_map(fn ($t) => (string) $t, array_filter($title, fn ($t) => is_string($t) && trim($t) !== ''));
        }

        return [(string) setting('default_locale', config('app.locale')) => (string) $title];
    }

    // ── What people see ───────────────────────────────────────────────────────────────

    /** A person's open notices, the most urgent first. @return Collection<int, AppAlert> */
    public function openFor(User $user): Collection
    {
        return AppAlert::current()->with('app:id,key,name')->where('user_id', $user->id)->orderByRaw('due_on is null, due_on')->orderBy('id')->limit(20)->get();
    }

    /** For the banner: what is not closed for today. @return Collection<int, AppAlert> */
    public function bannersFor(User $user): Collection
    {
        $today = Zone::now()->format('Y-m-d');

        return $this->openFor($user)->filter(fn (AppAlert $a) => $a->dismissed_on?->format('Y-m-d') !== $today)->values();
    }

    public function dismissForToday(User $user, int $id): void
    {
        $alert = AppAlert::where('user_id', $user->id)->findOrFail($id);
        $alert->forceFill(['dismissed_on' => Zone::now()->format('Y-m-d')])->saveQuietly();
    }

    /** Notices that were not confirmed for a while. */
    public function purge(): int
    {
        $old = AppAlert::where('expires_at', '<=', now())->get(['id', 'user_id']);
        $this->forgetNotifications($old);

        return AppAlert::whereIn('id', $old->pluck('id'))->delete();
    }

    /** The bell entries go with their notice: there is no record of what was once due. */
    private function forgetNotifications(Collection $alerts): void
    {
        if ($alerts->isEmpty()) {
            return;
        }
        $ids = $alerts->pluck('id')->flip();
        foreach (User::whereIn('id', $alerts->pluck('user_id')->unique())->get() as $user) {
            $user->notifications()->where('type', AppAlertRaised::class)->get()->filter(fn ($n) => $ids->has($n->data['app_alert_id'] ?? 0))->each->delete();
        }
    }
}
