<?php

namespace App\Services\Presence;

use App\Models\Presence as Row;
use App\Models\User;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * "Where do you work today?": in the office, remote or away, said by the person themselves, for today and up to two weeks ahead.
 *
 * What this is NOT, on purpose: nothing is detected (no network, badge or device), nothing is required, "not said" is never shown
 * as "absent", nobody can set it for somebody else, there is no report, no count per person, and no history: a day is deleted the
 * night after it has passed. Changes are not written to the audit trail either (that would be a list of whereabouts).
 */
class Presence
{
    /** Today and the 13 days after it. */
    public const HORIZON_DAYS = 14;

    public static function today(): string
    {
        return Zone::now()->format('Y-m-d');
    }

    /** @return string[] "Y-m-d" of the days that can be set */
    public function days(): array
    {
        $day = CarbonImmutable::createFromFormat('Y-m-d', self::today(), Zone::tz());

        return array_map(fn (int $i) => $day->addDays($i)->format('Y-m-d'), range(0, self::HORIZON_DAYS - 1));
    }

    /** Set (or, with null, take back) what a person says about one day. @throws ValidationException */
    public function set(User $user, string $day, ?string $status): void
    {
        abort_unless($user->can('presence.use'), 403);
        if (! in_array($day, $this->days(), true)) {
            throw ValidationException::withMessages(['day' => __('presence.errors.day', ['days' => self::HORIZON_DAYS])]);
        }
        if ($status === null || $status === '') {
            Row::where('user_id', $user->id)->whereDate('on', $day)->delete();

            return;
        }
        if (! in_array($status, Row::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => __('presence.errors.status')]);
        }
        Row::updateOrCreate(['user_id' => $user->id, 'on' => $day], ['status' => $status]);
    }

    /** Pressing the same answer again takes it back. */
    public function toggle(User $user, string $day, string $status): ?string
    {
        $current = Row::where('user_id', $user->id)->whereDate('on', $day)->value('status');
        $next = $current === $status ? null : $status;
        $this->set($user, $day, $next);

        return $next;
    }

    /** A person's own days: day => status. @return array<string, string> */
    public function plan(User $user): array
    {
        return Row::where('user_id', $user->id)->whereDate('on', '>=', self::today())->orderBy('on')->get(['on', 'status'])
            ->mapWithKeys(fn (Row $r) => [$r->on->format('Y-m-d') => $r->status])->all();
    }

    /** What each of these people said about this day: user id => status. People who said nothing are not in it. @param  int[]  $ids */
    public function forPeople(array $ids, ?string $day = null): array
    {
        if ($ids === []) {
            return [];
        }

        return Row::whereIn('user_id', $ids)->whereDate('on', $day ?? self::today())->pluck('status', 'user_id')->all();
    }

    /** How many (active) people said what about this day. Only totals. @return array{office: int, remote: int, away: int} */
    public function counts(?string $day = null): array
    {
        $rows = Row::whereDate('on', $day ?? self::today())->whereHas('user', fn ($q) => $q->where('is_active', true))->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return ['office' => (int) ($rows['office'] ?? 0), 'remote' => (int) ($rows['remote'] ?? 0), 'away' => (int) ($rows['away'] ?? 0)];
    }

    /** Everything a person said, gone (they take it all back, or leave). */
    public function clear(User $user): void
    {
        Row::where('user_id', $user->id)->delete();
    }

    /** Days that have passed are of no use to anybody. */
    public function purge(): int
    {
        return Row::whereDate('on', '<', self::today())->delete();
    }
}
