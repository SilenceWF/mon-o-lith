<?php

namespace App\Services\Visitors;

use App\Models\User;
use App\Models\Visitor;
use App\Notifications\VisitorArrived;
use App\Services\Audit;
use App\Services\Rooms\Zone;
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
        return $this->canSee($user, $visitor) && $visitor->arrived_at === null && $visitor->cancelled_at === null;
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
        if (! $arrivedNow && Visitor::hostedBy($host)->live()->whereNull('arrived_at')->whereDate('expected_on', '>=', Zone::now()->format('Y-m-d'))->count() >= self::MAX_UPCOMING) {
            throw ValidationException::withMessages(['name' => __('visitors.errors.limit', ['max' => self::MAX_UPCOMING])]);
        }

        $visitor = Visitor::create($this->fields($data) + ['host_id' => $host->id, 'created_by' => $by->id]);
        $visitor->ensureTicket();
        Audit::log('visitor.registered', $visitor, ['host' => $host->id]);
        if ($arrivedNow && $desk) {
            $this->checkIn($by, $visitor);
        }

        return $visitor;
    }

    public function update(User $by, Visitor $visitor, array $data): Visitor
    {
        abort_unless($this->canChange($by, $visitor), 403);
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
