<?php

namespace App\Services\Visitors;

use App\Models\User;
use App\Models\Visitor;
use App\Notifications\VisitorArrived;
use App\Services\Audit;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Visitors expected at the front desk. Anyone with "visitors.use" expects visitors of their own (and can change or cancel them
 * until they arrive); the front desk ("visitors.frontdesk") sees everybody, checks people in and out, and can register for any host.
 * Who may do what is decided here, so every page asks the same questions.
 */
class Visitors
{
    /** A person cannot queue up more than this many visitors still to come. */
    public const MAX_UPCOMING = 100;

    /** Most days one pass can cover (a contractor for a month or two). */
    public const PASS_MAX_DAYS = 62;

    /** Furthest ahead a visit can be announced. */
    public const MAX_DAYS_AHEAD = 366;

    public function canUse(?User $user): bool
    {
        return (bool) $user && $user->is_active && ($user->can('visitors.use') || $user->can('visitors.frontdesk'));
    }

    public function isFrontDesk(?User $user): bool
    {
        return (bool) $user && $user->is_active && $user->can('visitors.frontdesk');
    }

    /** Hosts see their own visitors; the front desk sees everyone's. */
    public function canSee(?User $user, Visitor $visitor): bool
    {
        return $this->isFrontDesk($user) || ($user && $user->is_active && $user->can('visitors.use') && $visitor->host_id === $user->id);
    }

    public function canChange(?User $user, Visitor $visitor): bool
    {
        if ($visitor->isPass()) {
            // A pass can be changed as long as there is a day of it still to come.
            return $this->canSee($user, $visitor) && $visitor->cancelled_at === null && $this->editableDays($visitor)->isNotEmpty();
        }

        return $this->canSee($user, $visitor) && $visitor->arrived_at === null && $visitor->cancelled_at === null;
    }

    /** The days of a pass that can still be changed: today and later, not cancelled, nobody arrived yet. @return \Illuminate\Support\Collection<int, Visitor> */
    public function editableDays(Visitor $visitor): Collection
    {
        return $visitor->days()->live()->whereNull('arrived_at')->whereDate('expected_on', '>=', Zone::now()->format('Y-m-d'))->orderBy('expected_on')->get();
    }

    /**
     * Announce a visitor.
     *
     * @param  array{name: string, company?: ?string, phone?: ?string, email?: ?string, locale?: ?string, purpose?: ?string, plate?: ?string, notes?: ?string, expected_on: string, expected_time?: ?string, host_id?: ?int}  $data
     *
     * @throws ValidationException
     */
    public function register(User $by, array $data, bool $arrivedNow = false): Visitor
    {
        abort_unless($this->canUse($by), 403);
        $desk = $this->isFrontDesk($by);
        $host = $by;
        if ($desk && ! empty($data['host_id']) && (int) $data['host_id'] !== $by->id) {
            $host = User::where('is_active', true)->find($data['host_id']);
            if (! $host) {
                throw ValidationException::withMessages(['hostId' => __('visitors.errors.host')]);
            }
        }
        $this->checkDate($data['expected_on'], $desk);
        if (! $arrivedNow && $this->upcomingCount($host) >= self::MAX_UPCOMING) {
            throw ValidationException::withMessages(['name' => __('visitors.errors.limit', ['max' => self::MAX_UPCOMING])]);
        }

        $days = $this->days($data, $desk);
        $passId = count($days) > 1 ? Str::lower(Str::random(16)) : null;
        $base = $this->fields($data) + ['host_id' => $host->id, 'created_by' => $by->id]
            + ($passId ? ['pass_id' => $passId, 'pass_until' => $data['until'], 'weekdays_only' => (bool) ($data['weekdays_only'] ?? false)] : []);
        $visitor = null;
        foreach ($days as $day) {
            $row = Visitor::create(array_replace($base, ['expected_on' => $day]));
            if ($visitor === null) {
                $visitor = $row->ensureTicket();
            } else {
                $row->forceFill(['token' => $visitor->token, 'code' => $visitor->code])->saveQuietly(); // one ticket for every day
            }
        }
        Audit::log('visitor.registered', $visitor, ['host' => $host->id, 'days' => count($days) > 1 ? count($days) : null]);
        $today = $visitor->days()->whereDate('expected_on', Zone::now()->format('Y-m-d'))->first();
        if ($arrivedNow && $desk && $today) {
            $this->checkIn($by, $today);
        }

        return $visitor;
    }

    public function update(User $by, Visitor $visitor, array $data): Visitor
    {
        abort_unless($this->canChange($by, $visitor), 403);
        if ($visitor->isPass()) {
            return $this->updatePass($by, $visitor, $data);
        }
        $this->checkDate($data['expected_on'], $this->isFrontDesk($by), $visitor->expected_on?->format('Y-m-d'));
        $changes = $this->fields($data);
        if ($this->isFrontDesk($by) && ! empty($data['host_id']) && (int) $data['host_id'] !== $visitor->host_id) {
            $host = User::where('is_active', true)->find($data['host_id']);
            if (! $host) {
                throw ValidationException::withMessages(['hostId' => __('visitors.errors.host')]);
            }
            $changes['host_id'] = $host->id;
        }
        $visitor->update($changes);

        return $visitor;
    }

    /** The days a visit covers: the one, or every day of a range (without weekends if asked). @return string[] "Y-m-d" */
    private function days(array $data, bool $desk): array
    {
        $first = (string) $data['expected_on'];
        $until = ! empty($data['until']) ? (string) $data['until'] : null;
        if ($until === null || $until === $first) {
            return [$first];
        }
        if ($until < $first) {
            throw ValidationException::withMessages(['until' => __('visitors.errors.pass_order')]);
        }
        if ($until > Zone::now()->addDays(self::MAX_DAYS_AHEAD)->format('Y-m-d')) {
            throw ValidationException::withMessages(['until' => __('visitors.errors.date')]);
        }
        $days = $this->daysBetween($first, $until, (bool) ($data['weekdays_only'] ?? false));
        if ($days === []) {
            throw ValidationException::withMessages(['until' => __('visitors.errors.pass_empty')]);
        }
        if (count($days) > self::PASS_MAX_DAYS) {
            throw ValidationException::withMessages(['until' => __('visitors.errors.pass_long', ['max' => self::PASS_MAX_DAYS])]);
        }

        return $days;
    }

    /** @return string[] */
    private function daysBetween(string $from, string $until, bool $weekdaysOnly): array
    {
        $out = [];
        $day = CarbonImmutable::createFromFormat('Y-m-d', $from, Zone::tz());
        for ($i = 0; $i < self::PASS_MAX_DAYS * 7 && $day->format('Y-m-d') <= $until; $i++, $day = $day->addDay()) {
            if (! $weekdaysOnly || $day->isWeekday()) {
                $out[] = $day->format('Y-m-d');
            }
        }

        return $out;
    }

    /** A pass counts once, however many days it covers. */
    private function upcomingCount(User $host): int
    {
        return Visitor::hostedBy($host)->live()->whereNull('arrived_at')->whereDate('expected_on', '>=', Zone::now()->format('Y-m-d'))->get(['id', 'pass_id'])
            ->unique(fn (Visitor $v) => $v->pass_id ?? 'v'.$v->id)->count();
    }

    /**
     * Changes a pass: the details go to every day still to come, and the range can be shortened or extended (days that
     * already happened are left as they were).
     */
    private function updatePass(User $by, Visitor $visitor, array $data): Visitor
    {
        $desk = $this->isFrontDesk($by);
        $editable = $this->editableDays($visitor);
        $changes = $this->fields($data);
        unset($changes['expected_on']);
        $hostId = null;
        if ($desk && ! empty($data['host_id']) && (int) $data['host_id'] !== $visitor->host_id) {
            $host = User::where('is_active', true)->find($data['host_id']);
            if (! $host) {
                throw ValidationException::withMessages(['hostId' => __('visitors.errors.host')]);
            }
            $hostId = $host->id;
        }

        $all = $visitor->days()->live()->orderBy('expected_on')->get();
        $started = $all->contains(fn (Visitor $v) => $v->arrived_at !== null || $v->expected_on->format('Y-m-d') < Zone::now()->format('Y-m-d'));
        $first = $started ? $all->first()->expected_on->format('Y-m-d') : (string) $data['expected_on'];
        $until = ! empty($data['until']) ? (string) $data['until'] : $first;
        $weekdays = (bool) ($data['weekdays_only'] ?? false);
        if (! $started) {
            $this->checkDate($first, $desk, $all->first()->expected_on->format('Y-m-d'));
        }
        $wanted = $until === $first ? [$first] : $this->days(['expected_on' => $first, 'until' => $until, 'weekdays_only' => $weekdays], $desk);
        $today = Zone::now()->format('Y-m-d');
        $existing = $all->keyBy(fn (Visitor $v) => $v->expected_on->format('Y-m-d'));
        $anchor = $all->first();
        $passFields = ['pass_until' => count($wanted) > 1 ? $until : null, 'weekdays_only' => $weekdays];

        foreach ($editable as $row) {
            $row->update($changes + ($hostId ? ['host_id' => $hostId] : []) + $passFields);
        }
        foreach ($existing as $date => $row) {
            if ($date >= $today && ! in_array($date, $wanted, true) && $row->arrived_at === null) {
                $row->update(['cancelled_at' => now()]); // the pass no longer covers that day
            }
        }
        foreach ($wanted as $date) {
            if ($date >= $today && ! $existing->has($date)) {
                $row = Visitor::create($changes + $passFields + ['expected_on' => $date, 'host_id' => $hostId ?? $anchor->host_id, 'created_by' => $by->id, 'pass_id' => $anchor->pass_id,
                    'token' => $anchor->token, 'code' => $anchor->code, 'invited_at' => $anchor->invited_at, 'briefing_ack_at' => $anchor->briefing_ack_at, 'briefing_via' => $anchor->briefing_via, 'briefing_hash' => $anchor->briefing_hash]);
            }
        }
        Audit::log('visitor.updated', $visitor, ['days' => count($wanted)]);

        return $visitor->fresh();
    }

    /** Cancels what is left of a pass: every day still to come that nobody has arrived on. */
    public function cancelPass(User $by, Visitor $visitor): int
    {
        abort_unless($this->canChange($by, $visitor), 403);
        $rows = $this->editableDays($visitor);
        foreach ($rows as $row) {
            $row->update(['cancelled_at' => now()]);
        }
        Audit::log('visitor.cancelled', $visitor, ['days' => $rows->count()]);

        return $rows->count();
    }

    public function cancel(User $by, Visitor $visitor): void
    {
        abort_unless($this->canChange($by, $visitor), 403);
        $visitor->update(['cancelled_at' => now()]);
        Audit::log('visitor.cancelled', $visitor);
    }

    /** At the front desk: they are here. Tells the host. */
    public function checkIn(User $desk, Visitor $visitor, ?string $badge = null): Visitor
    {
        abort_unless($this->isFrontDesk($desk) && $visitor->cancelled_at === null, 403);
        if ($visitor->arrived_at === null) {
            $visitor->update(['arrived_at' => now(), 'left_at' => null, 'badge' => $badge ? mb_substr(trim($badge), 0, 20) : $visitor->badge]);
            Audit::log('visitor.arrived', $visitor);
            $visitor->loadMissing('host');
            if ($visitor->host && $visitor->host->is_active && $visitor->host_id !== $desk->id) {
                $visitor->host->notify(new VisitorArrived($visitor));
            }
        }

        return $visitor;
    }

    public function checkOut(User $desk, Visitor $visitor): Visitor
    {
        abort_unless($this->isFrontDesk($desk) && $visitor->arrived_at !== null && $visitor->cancelled_at === null, 403);
        if ($visitor->left_at === null) {
            $visitor->update(['left_at' => now()]);
            Audit::log('visitor.left', $visitor);
        }

        return $visitor;
    }

    /** Checked in by mistake: back to "expected". */
    public function undoCheckIn(User $desk, Visitor $visitor): Visitor
    {
        abort_unless($this->isFrontDesk($desk) && $visitor->cancelled_at === null, 403);
        $visitor->update(['arrived_at' => null, 'left_at' => null]);
        Audit::log('visitor.arrival_undone', $visitor);

        return $visitor;
    }

    /** Visitors for the welcome slide on a wall display: today's, still expected or on site (names and companies only). */
    public function welcomeList(): array
    {
        $today = Zone::now()->format('Y-m-d');

        return Visitor::onDay($today)->live()->whereNull('left_at')->inDayOrder()->limit(12)
            ->get(['name', 'company', 'expected_time', 'arrived_at'])
            ->map(fn (Visitor $v) => ['name' => $v->name, 'company' => $v->company, 'time' => $v->expected_time, 'here' => $v->arrived_at !== null])->all();
    }

    /** @return array<string, mixed> only the columns people may fill in, trimmed */
    private function fields(array $data): array
    {
        $clean = fn (?string $v, int $max) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $max);

        return [
            'name' => mb_substr(trim((string) $data['name']), 0, 160),
            'company' => $clean($data['company'] ?? null, 160),
            'phone' => $clean($data['phone'] ?? null, 40),
            'email' => ($e = $clean($data['email'] ?? null, 190)) ? mb_strtolower($e) : null,
            'locale' => in_array($data['locale'] ?? null, ui_locales(), true) ? $data['locale'] : null,
            'purpose' => $clean($data['purpose'] ?? null, 200),
            'plate' => ($p = $clean($data['plate'] ?? null, 20)) ? mb_strtoupper($p) : null,
            'notes' => $clean($data['notes'] ?? null, 1000),
            'expected_on' => $data['expected_on'],
            'expected_time' => ! empty($data['expected_time']) ? substr((string) $data['expected_time'], 0, 5) : null,
        ];
    }

    /** People announce visits from today on; the desk may also write up one that already happened today or yesterday. */
    private function checkDate(string $date, bool $desk, ?string $unchanged = null): void
    {
        if ($date === $unchanged) {
            return;
        }
        $today = Zone::now();
        $earliest = $desk ? $today->subDay()->format('Y-m-d') : $today->format('Y-m-d');
        if ($date < $earliest || $date > $today->addDays(self::MAX_DAYS_AHEAD)->format('Y-m-d')) {
            throw ValidationException::withMessages(['date' => __('visitors.errors.date')]);
        }
    }
}
