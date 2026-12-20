<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\User;
use App\Services\Audit;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Taking equipment and vehicles and giving them back.
 *
 * This is a log, not a booking: nothing is reserved ahead. Somebody takes an item, it shows as in use with their name
 * until it comes back. Every method checks permissions itself (the screens only hide buttons), refuses to take what is
 * out or out of service, and writes to the audit trail. Whether an item is free is worked out from its loans.
 */
class Equipment
{
    public const MAX_AHEAD_DAYS = 90;

    // ── Who may do what ───────────────────────────────────────────────────────────────

    private function active(?User $user): bool
    {
        return $user !== null && $user->is_active;
    }

    public function canView(?User $user): bool
    {
        return $this->active($user) && $user->can('assets.view');
    }

    public function canUse(?User $user): bool
    {
        return $this->active($user) && $user->can('assets.use');
    }

    /** IT or reception: take or return on somebody else's behalf (department-scoped roles count for the items their department looks after). */
    public function canRecordFor(?User $user, Asset $asset): bool
    {
        return $this->active($user) && $user->can('assets.record_for_others', $asset);
    }

    public function canManage(?User $user): bool
    {
        return $this->active($user) && $user->can('assets.manage');
    }

    public function canSeeHistory(?User $user): bool
    {
        return $this->active($user) && $user->can('assets.history');
    }

    /** Shows the "Take" button: the item is there to be taken and this person may take it (for themselves or for others). */
    public function canTake(?User $user, Asset $asset): bool
    {
        return $asset->is_active && ! $asset->isOutOfService() && ($this->canUse($user) || $this->canRecordFor($user, $asset));
    }

    public function canReturn(?User $user, AssetLoan $loan): bool
    {
        if (! $loan->isOpen() || ! $this->active($user)) {
            return false;
        }
        $loan->loadMissing('asset');

        return ($loan->user_id === $user->id && $this->canUse($user)) || $this->canRecordFor($user, $loan->asset) || $this->canManage($user);
    }

    // ── Taking ────────────────────────────────────────────────────────────────────────

    /**
     * @param  array{user_id?: ?int, purpose?: ?string, return_date?: ?string, return_time?: ?string, fuel?: ?string}  $input
     *
     * @throws AssetException|AuthorizationException
     */
    public function take(User $actor, Asset $asset, array $input): AssetLoan
    {
        $asset->loadMissing('category');
        $holder = $this->holder($actor, $asset, $input);
        $purpose = $this->purpose($asset, $input);
        $expected = $this->expectedReturn($input);
        $fuel = $this->fuel($asset, $input['fuel'] ?? null);

        try {
            $loan = DB::transaction(function () use ($asset, $holder, $actor, $purpose, $expected, $fuel) {
                $fresh = Asset::query()->whereKey($asset->id)->lockForUpdate()->first();
                if (! $fresh || ! $fresh->is_active) {
                    throw AssetException::of('assets.errors.unknown');
                }
                if ($fresh->isOutOfService()) {
                    throw AssetException::of('assets.errors.out_of_service');
                }
                if ($open = AssetLoan::open()->where('asset_id', $fresh->id)->with('holder:id,name')->first()) {
                    throw AssetException::of('assets.errors.taken', ['name' => $open->holder?->name ?? '—']);
                }

                return AssetLoan::create([
                    'asset_id' => $fresh->id, 'user_id' => $holder->id, 'recorded_by' => $actor->id, 'taken_at' => now(),
                    'expected_return_at' => $expected, 'purpose' => $purpose, 'fuel_out' => $fuel, 'open_asset_id' => $fresh->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Two people at the same moment: the database let one of them in.
            throw AssetException::of('assets.errors.taken', ['name' => AssetLoan::open()->where('asset_id', $asset->id)->first()?->holder?->name ?? '—']);
        }

        Audit::log('asset.taken', $asset, [
            'holder' => $holder->id, 'for_other' => $holder->id !== $actor->id ?: null, 'purpose' => $purpose,
            'expected' => $expected?->toIso8601String(), 'fuel' => $fuel,
        ], $actor);

        return $loan;
    }

    // ── Returning ─────────────────────────────────────────────────────────────────────

    /**
     * @param  array{fuel?: ?string, note?: ?string}  $input
     *
     * @throws AssetException|AuthorizationException
     */
    public function giveBack(User $actor, AssetLoan $loan, array $input = []): AssetLoan
    {
        $loan->loadMissing('asset.category');
        if (! $this->canReturn($actor, $loan)) {
            throw $loan->isOpen() ? new AuthorizationException(__('assets.errors.not_allowed')) : AssetException::of('assets.errors.not_open');
        }
        $fuel = $this->fuel($loan->asset, $input['fuel'] ?? null);
        $note = trim((string) ($input['note'] ?? ''));
        if (mb_strlen($note) > 300) {
            throw AssetException::of('assets.errors.note');
        }

        // Claimed with one conditional UPDATE: two people (the holder and IT) returning it together cannot both succeed.
        $claimed = AssetLoan::query()->whereKey($loan->id)->whereNull('returned_at')->update([
            'returned_at' => now(), 'returned_recorded_by' => $actor->id, 'fuel_in' => $fuel, 'return_note' => $note !== '' ? $note : null, 'open_asset_id' => null,
        ]);
        if (! $claimed) {
            throw AssetException::of('assets.errors.not_open');
        }

        Audit::log('asset.returned', $loan->asset, ['holder' => $loan->user_id, 'for_other' => $loan->user_id !== $actor->id ?: null, 'fuel' => $fuel, 'overdue' => $loan->isOverdue() ?: null], $actor);

        return $loan->fresh();
    }

    // ── Overdue ───────────────────────────────────────────────────────────────────────

    /** Open loans that should have come back and whose holder has not been told in the last 24 hours. */
    public function overdueToRemind(): Builder
    {
        return AssetLoan::open()->whereNotNull('expected_return_at')->where('expected_return_at', '<', now())
            ->where(fn ($q) => $q->whereNull('overdue_notified_at')->orWhere('overdue_notified_at', '<', now()->subDay()));
    }

    // ── Input ─────────────────────────────────────────────────────────────────────────

    private function holder(User $actor, Asset $asset, array $input): User
    {
        $id = (int) ($input['user_id'] ?? 0);
        if ($id === 0 || $id === $actor->id) {
            // Permission only: whether the item is there to be taken is answered, with its own message, when taking it.
            if (! $this->canUse($actor)) {
                throw new AuthorizationException(__('assets.errors.not_allowed'));
            }

            return $actor;
        }
        if (! $this->canRecordFor($actor, $asset)) {
            throw new AuthorizationException(__('assets.errors.not_allowed'));
        }
        $holder = User::where('is_active', true)->find($id);
        if (! $holder) {
            throw AssetException::of('assets.errors.holder_unknown');
        }

        return $holder;
    }

    private function purpose(Asset $asset, array $input): ?string
    {
        $purpose = trim((string) ($input['purpose'] ?? ''));
        if (mb_strlen($purpose) > 160) {
            throw AssetException::of('assets.errors.purpose_long');
        }
        if ($purpose === '' && $asset->isVehicle()) {
            throw AssetException::of('assets.errors.purpose_required');
        }

        return $purpose !== '' ? $purpose : null;
    }

    private function expectedReturn(array $input): ?CarbonImmutable
    {
        $date = trim((string) ($input['return_date'] ?? ''));
        $time = trim((string) ($input['return_time'] ?? ''));
        if ($date === '' && $time === '') {
            return null;
        }
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw AssetException::of('assets.errors.return_invalid');
        }
        $at = Zone::utc($date, $time);
        if ($at->lte(now())) {
            throw AssetException::of('assets.errors.return_past');
        }
        if ($at->gt(now()->addDays(self::MAX_AHEAD_DAYS))) {
            throw AssetException::of('assets.errors.return_far', ['days' => self::MAX_AHEAD_DAYS]);
        }

        return $at;
    }

    /** Fuel level: asked for (and checked) for vehicles only. */
    private function fuel(Asset $asset, mixed $value): ?string
    {
        if (! $asset->isVehicle()) {
            return null;
        }
        if (! in_array($value, AssetLoan::FUEL, true)) {
            throw AssetException::of('assets.errors.fuel_required');
        }

        return $value;
    }
}
