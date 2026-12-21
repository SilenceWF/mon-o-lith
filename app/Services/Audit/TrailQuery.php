<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/** The filters of the audit trail page, as a query, so the page, its exports and the printed report agree on what "the selection" is. */
class TrailQuery
{
    /**
     * @param  array{q?: string, area?: string, actor?: string, from?: string, to?: string}  $f
     */
    public static function build(array $f): Builder
    {
        $tz = setting('timezone', config('app.timezone'));
        $search = (string) ($f['q'] ?? '');
        $area = (string) ($f['area'] ?? '');
        $actor = (string) ($f['actor'] ?? '');

        return AuditLog::query()
            ->when(preg_match('/^[a-z0-9_]+$/', $area), fn (Builder $q) => $q->where('action', 'like', $area.'.%'))
            // A person: what they did, and what was done to them (a role given, an account deactivated).
            ->when($actor !== '' && ctype_digit($actor), fn (Builder $q) => $q->where(fn ($w) => $w->where('actor_user_id', (int) $actor)->orWhere('target_user_id', (int) $actor)))
            ->when($search !== '', function (Builder $q) use ($search) {
                $term = '%'.str_replace(['%', '\\'], '', trim($search)).'%';
                $q->where(fn (Builder $w) => $w->where('action', 'like', $term)
                    ->orWhereHas('actor', fn ($a) => $a->where('name', 'like', $term)->orWhere('email', 'like', $term))
                    ->orWhereHas('target', fn ($t) => $t->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->when(self::day($f['from'] ?? ''), fn (Builder $q, Carbon $d) => $q->where('created_at', '>=', $d->copy()->shiftTimezone($tz)->startOfDay()->utc()->format('Y-m-d H:i:s')))
            ->when(self::day($f['to'] ?? ''), fn (Builder $q, Carbon $d) => $q->where('created_at', '<=', $d->copy()->shiftTimezone($tz)->endOfDay()->utc()->format('Y-m-d H:i:s')));
    }

    private static function day(string $value): ?Carbon
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::createFromFormat('Y-m-d', $value) : null;

        return $date ?: null;
    }

    /** "Signed in" for auth.login; the raw action when there is no translation. */
    public static function label(string $action): string
    {
        $key = 'admin.audit.actions.'.$action;
        $text = __($key);

        return is_string($text) && $text !== $key ? $text : $action;
    }
}
