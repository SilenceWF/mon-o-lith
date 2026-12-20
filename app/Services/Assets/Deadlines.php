<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetDeadline;
use App\Models\User;
use App\Notifications\AssetDeadlineDue;
use App\Services\Audit;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dates that run out for equipment and vehicles (insurance, KTEO, service, road tax, warranty…) and the nudges before they do.
 *
 * A deadline is announced when it comes within 30, 14, 7 and 1 day, on the day, and then once a week for as long as it is overdue.
 * Each step is announced once; renewing (a new date) starts over. The people told are those who run the equipment catalogue
 * ("assets.manage") and whoever has the item right now (the driver of a company car), each in their own language.
 */
class Deadlines
{
    /** Days before the due date at which people are told, closest last. */
    public const STAGES = [30, 14, 7, 1, 0];

    /** Once overdue: how often the reminder is repeated, in days. */
    public const REPEAT_OVERDUE_DAYS = 7;

    public function __construct(private Equipment $equipment) {}

    public function can(?User $user): bool
    {
        return $this->equipment->canManage($user);
    }

    /**
     * Which step a deadline has reached: the smallest of STAGES that its remaining days fit in; -1 once overdue; null while
     * it is more than 30 days away.
     */
    public static function stageFor(int $daysLeft): ?int
    {
        if ($daysLeft < 0) {
            return -1;
        }
        foreach (array_reverse(self::STAGES) as $stage) {
            if ($daysLeft <= $stage) {
                return $stage;
            }
        }

        return null;
    }

    /** Does this deadline need telling about today? */
    public static function isDue(AssetDeadline $deadline, string $today): bool
    {
        $stage = self::stageFor($deadline->daysLeft($today));
        if ($stage === null) {
            return false;
        }
        if ($deadline->notified_stage === null || $stage < $deadline->notified_stage) {
            return true;
        }

        return $stage === -1 && $deadline->notified_at !== null && $deadline->notified_at->lte(now()->subDays(self::REPEAT_OVERDUE_DAYS));
    }

    /** Tell the people who look after what is coming up or overdue. Safe to run as often as you like. @return int notifications sent */
    public function remind(): int
    {
        $today = Zone::now()->format('Y-m-d');
        $managers = null;
        $sent = 0;

        AssetDeadline::with(['asset.openLoan.holder'])->whereHas('asset', fn ($q) => $q->where('is_active', true))
            ->where('due_on', '<=', Zone::now()->addDays(max(self::STAGES))->format('Y-m-d'))
            ->orderBy('due_on')->chunkById(100, function ($deadlines) use ($today, &$managers, &$sent) {
                foreach ($deadlines as $deadline) {
                    if (! self::isDue($deadline, $today)) {
                        continue;
                    }
                    $stage = self::stageFor($deadline->daysLeft($today));
                    // Claim this step first (nobody else changed it since it was read), so two runs at the same moment tell people once.
                    $claim = AssetDeadline::whereKey($deadline->id)->where('due_on', $deadline->due_on->format('Y-m-d'));
                    foreach (['notified_stage', 'notified_at'] as $column) {
                        ($was = $deadline->getRawOriginal($column)) === null ? $claim->whereNull($column) : $claim->where($column, $was);
                    }
                    $claimed = $claim->update(['notified_stage' => $stage, 'notified_at' => now()]);
                    if (! $claimed) {
                        continue;
                    }
                    $deadline->notified_stage = $stage;
                    $managers ??= $this->managers();
                    foreach ($this->recipients($deadline, $managers) as $person) {
                        try {
                            $person->notify(new AssetDeadlineDue($deadline));
                            $sent++;
                        } catch (Throwable $e) {
                            report($e);
                        }
                    }
                }
            });

        return $sent;
    }

    /** The people who run the catalogue, plus whoever has the item now. @return Collection<int, User> */
    public function recipients(AssetDeadline $deadline, ?Collection $managers = null): Collection
    {
        $people = ($managers ?? $this->managers())->keyBy('id');
        $holder = $deadline->asset?->openLoan?->holder;
        if ($holder && $holder->is_active) {
            $people[$holder->id] = $holder;
        }

        return $people->values();
    }

    /** @return Collection<int, User> */
    private function managers(): Collection
    {
        return User::where('is_active', true)->get()->filter(fn (User $u) => $u->hasPermission('assets.manage'))->values();
    }

    // ── Changing ──────────────────────────────────────────────────────────────────────

    /**
     * @param  array{asset_id: int, kind: string, title?: ?string, due_on: string, notes?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function save(User $by, array $data, ?AssetDeadline $deadline = null): AssetDeadline
    {
        abort_unless($this->can($by), 403);
        if (! in_array($data['kind'], AssetDeadline::KINDS, true) || ! Asset::whereKey($data['asset_id'])->exists()) {
            throw ValidationException::withMessages(['kind' => __('assets.deadlines.errors.invalid')]);
        }
        $title = $data['kind'] === 'other' ? (trim((string) ($data['title'] ?? '')) ?: null) : null;
        if ($data['kind'] === 'other' && $title === null) {
            throw ValidationException::withMessages(['title' => __('assets.deadlines.errors.title')]);
        }
        $values = [
            'asset_id' => $data['asset_id'], 'kind' => $data['kind'], 'title' => $title,
            'due_on' => $data['due_on'], 'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];
        if ($deadline) {
            // A new date, or a different item or kind, is a different story: tell people about it from the start.
            if ($deadline->due_on->format('Y-m-d') !== $data['due_on'] || $deadline->asset_id !== (int) $data['asset_id'] || $deadline->kind !== $data['kind']) {
                $values += ['notified_stage' => null, 'notified_at' => null];
            }
            $deadline->update($values);
            Audit::log('asset.deadline_updated', $deadline->asset, ['deadline' => $deadline->id, 'kind' => $deadline->kind]);
        } else {
            $deadline = AssetDeadline::create($values);
            Audit::log('asset.deadline_added', $deadline->asset, ['deadline' => $deadline->id, 'kind' => $deadline->kind]);
        }

        return $deadline;
    }

    /** Renewed: the new date, and the reminders start over. */
    public function renew(User $by, AssetDeadline $deadline, string $newDate): AssetDeadline
    {
        abort_unless($this->can($by), 403);
        $deadline->update(['due_on' => $newDate, 'notified_stage' => null, 'notified_at' => null]);
        Audit::log('asset.deadline_renewed', $deadline->asset, ['deadline' => $deadline->id, 'kind' => $deadline->kind, 'until' => $newDate]);

        return $deadline;
    }

    public function delete(User $by, AssetDeadline $deadline): void
    {
        abort_unless($this->can($by), 403);
        Audit::log('asset.deadline_removed', $deadline->asset, ['deadline' => $deadline->id, 'kind' => $deadline->kind]);
        $deadline->delete();
    }

    /** What the next renewal date suggests: the usual period from the later of today and the old date. */
    public function suggestedRenewal(AssetDeadline $deadline): string
    {
        $from = max(Zone::now()->format('Y-m-d'), $deadline->due_on->format('Y-m-d'));

        return CarbonImmutable::createFromFormat('Y-m-d', $from, 'UTC')->addMonths(AssetDeadline::RENEWAL_MONTHS[$deadline->kind] ?? 12)->format('Y-m-d');
    }
}
