<?php

namespace App\Services\Onboarding;

use App\Models\AssetLoan;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Onboarding;
use App\Models\OnboardingItem;
use App\Models\OnboardingStep;
use App\Models\OnboardingTemplate;
use App\Models\User;
use App\Notifications\OnboardingAssigned;
use App\Services\Audit;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Zone;
use App\Support\Privacy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * New-starter checklists: what a person needs on their first days, made from the templates of their department (and the ones for
 * everybody), with an owner for each step: the new person, their manager, or whoever holds a role such as IT or HR.
 *
 * Steps about equipment are done by themselves once the person holds an item of that kind; steps about a room can book it.
 * A checklist is a copy: changing a template later never rewrites one that is under way.
 */
class Onboardings
{
    /** A checklist can start up to a month ago (somebody forgot) and up to a year ahead. */
    public const PAST_DAYS = 31;

    public const AHEAD_DAYS = 366;

    public function __construct(private Bookings $bookings) {}

    public function canManage(?User $user): bool
    {
        return (bool) $user?->can('onboarding.manage');
    }

    // ── Who does what ─────────────────────────────────────────────────────────────────

    /** The people a step is for. @return int[] */
    public function ownerIds(Onboarding $onboarding, OnboardingItem $item): array
    {
        return match ($item->owner) {
            'starter' => [$onboarding->user_id],
            'manager' => array_filter([$onboarding->manager_id]),
            'role' => $item->owner_role ? User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('roles.key', $item->owner_role))->pluck('id')->all() : [],
            default => [],
        };
    }

    public function owns(User $user, Onboarding $onboarding, OnboardingItem $item): bool
    {
        return match ($item->owner) {
            'starter' => $onboarding->user_id === $user->id,
            'manager' => $onboarding->manager_id === $user->id,
            'role' => $item->owner_role !== null && $user->hasRole($item->owner_role),
            default => false,
        };
    }

    public function canTick(User $actor, Onboarding $onboarding, OnboardingItem $item): bool
    {
        return $actor->is_active && ($this->canManage($actor) || $this->owns($actor, $onboarding, $item));
    }

    /** The starter, their manager, whoever has a step, and the people who run onboarding. */
    public function canSee(?User $user, Onboarding $onboarding): bool
    {
        if (! $user || ! $user->can('onboarding.use') && ! $this->canManage($user)) {
            return false;
        }
        if ($this->canManage($user) || $onboarding->user_id === $user->id || $onboarding->manager_id === $user->id) {
            return true;
        }

        return $onboarding->items->contains(fn (OnboardingItem $i) => $this->owns($user, $onboarding, $i));
    }

    // ── Templates ─────────────────────────────────────────────────────────────────────

    /** The templates for everybody and for the person's departments. @return Collection<int, OnboardingTemplate> */
    public function templatesFor(User $starter): Collection
    {
        $departments = $starter->departments()->pluck('departments.id')->all();

        return OnboardingTemplate::with('steps')->where(fn ($q) => $q->whereNull('department_id')->orWhereIn('department_id', $departments))
            ->orderByRaw('department_id is not null')->orderBy('id')->get();
    }

    // ── Starting ──────────────────────────────────────────────────────────────────────

    /**
     * Start somebody's checklist from the templates that apply to them.
     *
     * @throws ValidationException
     */
    public function start(User $by, User $starter, string $startDate, ?int $managerId = null): Onboarding
    {
        abort_unless($this->canManage($by), 403);
        $errors = [];
        if ($starter->isAnonymised()) {
            $errors['userId'] = __('onboarding.errors.person');
        } elseif (Onboarding::active()->where('user_id', $starter->id)->exists()) {
            $errors['userId'] = __('onboarding.errors.already');
        }
        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $startDate, Zone::tz());
        } catch (\Throwable) {
            $date = null;
        }
        $today = Zone::now()->startOfDay();
        if (! $date || $date->format('Y-m-d') !== $startDate || $date->lt($today->subDays(self::PAST_DAYS)) || $date->gt($today->addDays(self::AHEAD_DAYS))) {
            $errors['startDate'] = __('onboarding.errors.date');
        }
        $templates = $this->templatesFor($starter);
        $steps = $templates->flatMap(fn (OnboardingTemplate $t) => $t->steps);
        if (! $errors && $steps->isEmpty()) {
            $errors['userId'] = __('onboarding.errors.no_template');
        }
        $manager = $managerId ? User::where('is_active', true)->find($managerId) : null;
        if ($managerId && ! $manager) {
            $errors['managerId'] = __('onboarding.errors.manager');
        } elseif (! $manager && $steps->contains(fn (OnboardingStep $s) => $s->owner === 'manager')) {
            $errors['managerId'] = __('onboarding.errors.manager_needed');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $onboarding = Onboarding::create(['user_id' => $starter->id, 'manager_id' => $manager?->id, 'created_by' => $by->id, 'start_date' => $startDate]);
        $n = 0;
        foreach ($steps as $step) {
            $onboarding->items()->create([
                'sort' => $n++, 'title' => $step->title, 'detail' => $step->detail, 'owner' => $step->owner, 'owner_role' => $step->owner_role, 'kind' => $step->kind,
                'asset_category_id' => $step->asset_category_id, 'room_id' => $step->room_id, 'room_time' => $step->room_time, 'room_minutes' => $step->room_minutes,
                'url' => $step->url, 'due_on' => $date->addDays((int) $step->day_offset)->format('Y-m-d'),
            ]);
        }
        Audit::log('onboarding.started', $onboarding, ['items' => $n, 'templates' => $templates->count()]);
        $this->tellOwners($onboarding->load('items', 'user'));

        return $onboarding;
    }

    /** Each person who has steps is told once, with how many. */
    private function tellOwners(Onboarding $onboarding): void
    {
        $counts = [];
        foreach ($onboarding->items as $item) {
            foreach ($this->ownerIds($onboarding, $item) as $id) {
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            }
        }
        if ($counts === []) {
            return;
        }
        foreach (User::where('is_active', true)->whereIn('id', array_keys($counts))->get() as $person) {
            $person->notify(new OnboardingAssigned($onboarding, $counts[$person->id]));
        }
    }

    // ── Doing the steps ───────────────────────────────────────────────────────────────

    /** Done by hand, or by itself: the equipment is with the person, or the room is booked. */
    public function isDone(OnboardingItem $item, ?Onboarding $onboarding = null): bool
    {
        if ($item->done_at !== null) {
            return true;
        }
        $onboarding ??= $item->onboarding;

        return match ($item->kind) {
            'equipment' => $item->asset_category_id !== null && AssetLoan::where('user_id', $onboarding->user_id)
                ->whereHas('asset', fn ($q) => $q->where('category_id', $item->asset_category_id))
                ->where(fn ($q) => $q->whereNull('returned_at')->orWhere('taken_at', '>=', $onboarding->created_at))->exists(),
            'room' => $item->booking_id !== null && Booking::holding()->whereKey($item->booking_id)->exists(),
            default => false,
        };
    }

    /** Is a step done without anybody ticking it? */
    public function isAutomatic(OnboardingItem $item): bool
    {
        return $item->done_at === null && $this->isDone($item);
    }

    /** Tick or untick a step. Whoever it is for may, and the people who run onboarding. */
    public function tick(User $actor, OnboardingItem $item, bool $done): void
    {
        $onboarding = $item->onboarding;
        abort_unless($this->canTick($actor, $onboarding, $item), 403);
        $item->forceFill($done ? ['done_at' => now(), 'done_by' => $actor->id] : ['done_at' => null, 'done_by' => null])->save();
        $this->refresh($onboarding->fresh('items'));
    }

    /** Finished when every step is done; open again when one is un-ticked. */
    public function refresh(Onboarding $onboarding): Onboarding
    {
        $all = $onboarding->items->isNotEmpty() && $onboarding->items->every(fn (OnboardingItem $i) => $this->isDone($i, $onboarding));
        if ($all && $onboarding->completed_at === null) {
            $onboarding->forceFill(['completed_at' => now()])->save();
            Audit::log('onboarding.completed', $onboarding);
        } elseif (! $all && $onboarding->completed_at !== null) {
            $onboarding->forceFill(['completed_at' => null])->save();
        }

        return $onboarding;
    }

    /** (done, total) */
    public function progress(Onboarding $onboarding): array
    {
        $items = $onboarding->relationLoaded('items') ? $onboarding->items : $onboarding->items()->get();

        return [$items->filter(fn (OnboardingItem $i) => $this->isDone($i, $onboarding))->count(), $items->count()];
    }

    /** Book the room of a step for its day, in the name of the person who presses the button. @throws BookingException */
    public function bookRoom(User $actor, OnboardingItem $item): Booking
    {
        $onboarding = $item->onboarding->loadMissing('user');
        abort_unless($item->kind === 'room' && $item->room_id !== null && $this->canTick($actor, $onboarding, $item), 403);
        if ($item->booking_id !== null && Booking::holding()->whereKey($item->booking_id)->exists()) {
            throw BookingException::of('onboarding.errors.booked');
        }
        $start = $item->room_time ?: '10:00';
        $end = CarbonImmutable::createFromFormat('H:i', $start)->addMinutes((int) ($item->room_minutes ?: 60))->format('H:i');
        $type = BookingType::where('key', 'internal')->first() ?? BookingType::orderBy('id')->first();
        $booking = $this->bookings->create($actor, [
            'room_id' => $item->room_id, 'title' => __('onboarding.booking_title', ['name' => $onboarding->user->name], $actor->preferredLocale()),
            'date' => $item->due_on->format('Y-m-d'), 'start' => $start, 'end' => $end, 'type_id' => $type?->id, 'description' => null, 'attendees' => 2,
        ])->first();
        $item->forceFill(['booking_id' => $booking->id])->save();
        $this->refresh($onboarding->fresh('items'));

        return $booking;
    }

    /** Take a checklist away (made for the wrong person, or not needed). */
    public function cancel(User $by, Onboarding $onboarding): void
    {
        abort_unless($this->canManage($by), 403);
        Audit::log('onboarding.cancelled', $onboarding);
        $onboarding->delete();
    }

    // ── Lists ─────────────────────────────────────────────────────────────────────────

    /**
     * Steps still open for this person, in checklists that are not finished, soonest first.
     *
     * @return Collection<int, OnboardingItem>
     */
    public function waiting(User $user, int $limit = 100): Collection
    {
        $roles = $user->roles->pluck('key')->unique()->all();
        $items = OnboardingItem::with('onboarding.user')->whereNull('done_at')
            ->whereHas('onboarding', fn ($q) => $q->active()->whereHas('user', fn ($u) => $u->whereNull('anonymised_at')))
            ->where(function ($q) use ($user, $roles) {
                $q->where(fn ($w) => $w->where('owner', 'starter')->whereHas('onboarding', fn ($o) => $o->where('user_id', $user->id)))
                    ->orWhere(fn ($w) => $w->where('owner', 'manager')->whereHas('onboarding', fn ($o) => $o->where('manager_id', $user->id)));
                if ($roles) {
                    $q->orWhere(fn ($w) => $w->where('owner', 'role')->whereIn('owner_role', $roles));
                }
            })->orderBy('due_on')->orderBy('sort')->limit($limit)->get();

        return $items->reject(fn (OnboardingItem $i) => $this->isDone($i, $i->onboarding))->values();
    }

    /** Checklists the person may open, unfinished first. @return Collection<int, Onboarding> */
    public function visibleTo(User $user): Collection
    {
        $query = Onboarding::with('user:id,name', 'manager:id,name', 'items')->orderByRaw('completed_at is not null')->orderBy('start_date', 'desc');
        if (! $this->canManage($user)) {
            $roles = $user->roles->pluck('key')->unique()->all();
            $query->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('manager_id', $user->id)
                ->orWhereHas('items', fn ($i) => $i->where('owner', 'role')->whereIn('owner_role', $roles ?: [''])));
        }

        return $query->limit(200)->get();
    }

    // ── Retention ─────────────────────────────────────────────────────────────────────

    /** A checklist is not kept for ever: some time after it was finished (or, if never finished, after it started) it is deleted. */
    public function purge(): int
    {
        $cutoff = now()->subDays(app(Privacy::class)->value('onboarding'));

        return Onboarding::where(fn ($q) => $q->where('completed_at', '<', $cutoff)->orWhere(fn ($w) => $w->whereNull('completed_at')->where('start_date', '<', $cutoff->format('Y-m-d'))))->delete();
    }
}
