<?php

namespace App\Services\Rooms;

use App\Events\BookingChanged;
use App\Models\Booking;
use App\Models\BookingSeries;
use App\Models\BookingType;
use App\Models\Room;
use App\Models\User;
use App\Services\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Making, changing, cancelling and deciding on bookings.
 *
 * Every method checks permissions itself (the screens only hide buttons), checks the room's rules, checks
 * for clashes inside a transaction that holds the room, records the change in the audit trail and tells
 * the rest of the app (BookingChanged) and the people involved (Notifier).
 */
class Bookings
{
    /** How far ahead repeating bookings are materialised; the nightly command keeps this window moving. */
    public const HORIZON_MONTHS = 12;

    public const SCOPES = ['this', 'following', 'all'];

    public function __construct(private Recurrence $recurrence, private BookingRules $rules, private Notifier $notifier) {}

    // ── Who may do what ────────────────────────────────────────────────────────────────

    public function canBook(?User $user, Room $room): bool
    {
        return $user !== null && $user->is_active && $user->can('rooms.book', $room);
    }

    public function isOwner(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id || $booking->created_by === $user->id;
    }

    /** Titles, people and descriptions: people with rooms.view, and the person a booking is for. */
    public function canView(?User $user, Booking $booking): bool
    {
        return $user !== null && $user->is_active && ($this->isOwner($user, $booking) || $user->can('rooms.view', $booking->room));
    }

    public function canEdit(?User $user, Booking $booking): bool
    {
        if ($user === null || ! $user->is_active) {
            return false;
        }
        if ($user->can('rooms.edit_any', $booking->room)) {
            return true;
        }

        return $this->isOwner($user, $booking) && $user->can('rooms.book', $booking->room);
    }

    /** May this person move (or change the length of) the booking from the calendar? Past bookings are locked except for room managers. */
    public function canMove(?User $user, Booking $booking): bool
    {
        if (! $this->canEdit($user, $booking) || ! in_array($booking->status, Booking::HOLDING, true)) {
            return false;
        }

        return ! $booking->hasEnded() || $user->can('rooms.manage', $booking->room);
    }

    public function canApprove(?User $user, Booking $booking): bool
    {
        return $user !== null && $user->is_active && $user->can('rooms.approve', $booking->room);
    }

    /**
     * Tentative bookings still to come that this person may decide on, soonest first.
     *
     * @return Collection<int, Booking>
     */
    public function pendingFor(User $user): Collection
    {
        if (! $user->is_active || ! $user->hasPermissionAnywhere('rooms.approve')) {
            return collect();
        }

        return Booking::where('status', Booking::TENTATIVE)->where('ends_at', '>', now())
            ->with(['room.area', 'owner:id,name,email', 'type'])->orderBy('starts_at')->get()
            ->filter(fn (Booking $b) => $user->can('rooms.approve', $b->room))->values();
    }

    // ── Create ─────────────────────────────────────────────────────────────────────────

    /**
     * @param  array{room_id: int, title: string, date: string, start: string, end: string, type_id?: ?int, description?: ?string, attendees?: ?int, user_id?: ?int, repeat?: ?array}  $input
     * @return Collection<int, Booking> the bookings made (one, or every occurrence of a repeating booking)
     *
     * @throws BookingException|AuthorizationException
     */
    public function create(User $actor, array $input): Collection
    {
        $room = Room::with('blockedTypes')->find((int) ($input['room_id'] ?? 0));
        if (! $room) {
            throw BookingException::of('rooms.errors.room_unknown');
        }
        if (! $this->canBook($actor, $room)) {
            throw new AuthorizationException(__('rooms.errors.not_allowed'));
        }
        $owner = $this->owner($actor, $room, $input);
        $fields = $this->fields($input);
        [$date, $startTime, $endTime] = $this->times($input);
        $start = Zone::utc($date, $startTime);
        $end = Zone::utc($date, $endTime);
        $bypass = $actor->can('rooms.manage', $room);

        $problems = $this->rules->shape($room, $start, $end, $fields['type'], $fields['attendees']);
        if (! $bypass) {
            array_push($problems, ...$this->rules->timing($room, $start, $end));
        }
        if ($problems) {
            throw new BookingException(array_values(array_unique($problems)));
        }

        $rule = null;
        $horizon = Zone::now()->addMonths(self::HORIZON_MONTHS)->format('Y-m-d');
        $occurrences = [[$start, $end, $date]];
        if (! empty($input['repeat']['freq'])) {
            try {
                $rule = $this->recurrence->normalise($input['repeat']);
            } catch (InvalidArgumentException $e) {
                throw BookingException::of($e->getMessage());
            }
            if ($rule['until'] !== null && $rule['until'] < $date) {
                throw BookingException::of('rooms.errors.repeat_until');
            }
            $occurrences = $this->recurrence->occurrences($date, $startTime, (int) $start->diffInMinutes($end), $rule, $horizon);
        }

        $status = $room->requires_approval && ! $actor->can('rooms.approve', $room) ? Booking::TENTATIVE : Booking::CONFIRMED;

        $created = DB::transaction(function () use ($room, $owner, $actor, $fields, $occurrences, $rule, $date, $startTime, $start, $end, $status, $horizon) {
            $this->lock($room->id);
            $this->assertFree($room->id, $occurrences);

            $series = null;
            if ($rule !== null) {
                $last = end($occurrences)[2];
                $ended = ($rule['until'] !== null && $rule['until'] <= $horizon) || ($rule['count'] !== null && count($occurrences) >= $rule['count']);
                $series = BookingSeries::create([
                    'room_id' => $room->id, 'user_id' => $owner->id, 'rule' => $rule, 'starts_on' => $date, 'start_time' => substr($startTime, 0, 5),
                    'duration_minutes' => (int) $start->diffInMinutes($end), 'timezone' => Zone::tz(), 'generated_until' => $ended ? $last : $horizon,
                    'is_ended' => $ended, 'title' => $fields['title'], 'description' => $fields['description'], 'type_id' => $fields['type']?->id, 'attendees' => $fields['attendees'],
                ]);
            }

            return collect($occurrences)->map(fn ($o) => Booking::create([
                'room_id' => $room->id, 'user_id' => $owner->id, 'title' => $fields['title'], 'description' => $fields['description'],
                'starts_at' => $o[0], 'ends_at' => $o[1], 'type_id' => $fields['type']?->id, 'status' => $status,
                'series_id' => $series?->id, 'attendees' => $fields['attendees'], 'created_by' => $actor->id, 'updated_by' => $actor->id,
            ]));
        });

        $first = $created->first();
        Audit::log('booking.created', $first, [
            'room' => $room->key, 'start' => $first->starts_at->toIso8601String(), 'end' => $first->ends_at->toIso8601String(),
            'status' => $status, 'for' => $owner->id === $actor->id ? null : $owner->id, 'occurrences' => $created->count() > 1 ? $created->count() : null,
        ], $actor);
        $this->changed($room->id, 'created', $created);
        $this->notifier->booking($status === Booking::TENTATIVE ? 'pending' : 'confirmed', $first->load(['room', 'owner', 'type']));

        return $created;
    }

    // ── Change ─────────────────────────────────────────────────────────────────────────

    /**
     * Change a booking. For a repeating booking $scope says how far: this occurrence only (it then stands apart from
     * its series), this and the following ones, or all that are still to come. With "following" and "all" the day
     * of each occurrence is kept; only the time, room, title and so on change.
     *
     * @return Collection<int, Booking> the bookings changed
     *
     * @throws BookingException|AuthorizationException
     */
    public function update(User $actor, Booking $booking, array $input, string $scope = 'this'): Collection
    {
        $booking->loadMissing('room');
        if (! $this->canEdit($actor, $booking)) {
            throw new AuthorizationException(__('rooms.errors.not_allowed'));
        }
        $scope = in_array($scope, self::SCOPES, true) && $booking->series_id ? $scope : 'this';

        $room = Room::with('blockedTypes')->find((int) ($input['room_id'] ?? $booking->room_id));
        if (! $room || ! $this->canBook($actor, $room) && ! $actor->can('rooms.edit_any', $room ?? $booking->room)) {
            throw new AuthorizationException(__('rooms.errors.not_allowed'));
        }
        $bypass = $actor->can('rooms.manage', $room);
        if ($booking->hasEnded() && ! $bypass) {
            throw BookingException::of('rooms.errors.past_locked');
        }
        $owner = array_key_exists('user_id', $input) && $input['user_id'] ? $this->owner($actor, $room, $input + ['user_id' => $booking->user_id]) : ($booking->owner ?? $actor);
        $fields = $this->fields($input);
        [$date, $startTime, $endTime] = $this->times($input);
        $minutes = (int) Zone::utc($date, $startTime)->diffInMinutes(Zone::utc($date, $endTime));

        $targets = $this->targets($actor, $booking, $scope);
        $pairs = [];
        foreach ($targets as $t) {
            $day = $scope === 'this' ? $date : $t->localStart()->format('Y-m-d');
            $s = Zone::utc($day, $startTime);
            $pairs[$t->id] = [$s, $s->addMinutes($minutes), $day];
        }

        $problems = $this->rules->shape($room, $pairs[$booking->id][0], $pairs[$booking->id][1], $fields['type'], $fields['attendees']);
        $timeChanged = $room->id !== $booking->room_id
            || $pairs[$booking->id][0]->ne(CarbonImmutable::instance($booking->starts_at)) || $pairs[$booking->id][1]->ne(CarbonImmutable::instance($booking->ends_at));
        if (! $bypass && $timeChanged) {
            array_push($problems, ...$this->rules->timing($room, $pairs[$booking->id][0], $pairs[$booking->id][1]));
        }
        if ($problems) {
            throw new BookingException(array_values(array_unique($problems)));
        }

        $needsApproval = $timeChanged && $room->requires_approval && ! $actor->can('rooms.approve', $room);

        $changed = DB::transaction(function () use ($room, $booking, $targets, $pairs, $fields, $owner, $actor, $scope, $startTime, $minutes, $needsApproval) {
            $this->lock($room->id);
            if ($room->id !== $booking->room_id) {
                $this->lock($booking->room_id);
            }
            $this->assertFree($room->id, array_values($pairs), $targets->pluck('id')->all());

            foreach ($targets as $t) {
                [$s, $e] = $pairs[$t->id];
                $t->forceFill([
                    'room_id' => $room->id, 'title' => $fields['title'], 'description' => $fields['description'], 'type_id' => $fields['type']?->id,
                    'attendees' => $fields['attendees'], 'user_id' => $owner->id, 'starts_at' => $s, 'ends_at' => $e, 'updated_by' => $actor->id,
                    'series_exception' => ($t->series_id && $scope === 'this') || (bool) $t->series_exception,
                ]);
                if ($needsApproval) {
                    $t->status = Booking::TENTATIVE;
                    $t->decided_by = $t->decided_at = $t->decision_note = null;
                }
                $t->save();
            }
            if ($booking->series_id && $scope !== 'this') {
                $booking->series?->update([
                    'room_id' => $room->id, 'start_time' => substr($startTime, 0, 5), 'duration_minutes' => $minutes, 'title' => $fields['title'],
                    'description' => $fields['description'], 'type_id' => $fields['type']?->id, 'attendees' => $fields['attendees'], 'user_id' => $owner->id,
                ]);
            }

            return $targets;
        });

        Audit::log('booking.updated', $booking, ['room' => $room->key, 'scope' => $booking->series_id ? $scope : null, 'count' => $changed->count() > 1 ? $changed->count() : null], $actor);
        $this->changed($room->id, 'updated', $changed);
        if ($needsApproval) {
            $this->notifier->booking('pending', $booking->fresh(['room', 'owner', 'type']));
        }

        return $changed;
    }

    /**
     * Cancel a booking (or the occurrences $scope names). Cancelled bookings stay in the history but free the room.
     *
     * @return int how many bookings were cancelled
     */
    public function cancel(User $actor, Booking $booking, string $scope = 'this'): int
    {
        $booking->loadMissing('room');
        if (! $this->canEdit($actor, $booking)) {
            throw new AuthorizationException(__('rooms.errors.not_allowed'));
        }
        if ($booking->hasEnded() && ! $actor->can('rooms.manage', $booking->room)) {
            throw BookingException::of('rooms.errors.past_locked');
        }
        $scope = in_array($scope, self::SCOPES, true) && $booking->series_id ? $scope : 'this';
        $targets = $this->targets($actor, $booking, $scope);

        DB::transaction(function () use ($targets, $booking, $scope, $actor) {
            foreach ($targets as $t) {
                $t->forceFill(['status' => Booking::CANCELLED, 'updated_by' => $actor->id, 'series_exception' => ($t->series_id && $scope === 'this') || (bool) $t->series_exception])->save();
            }
            // Nothing more is created for a series that was cancelled from here on.
            if ($booking->series_id && $scope !== 'this') {
                $series = $booking->series;
                $series->update($scope === 'all' || $series->bookings()->holding()->doesntExist()
                    ? ['is_ended' => true]
                    : ['rule' => array_merge($series->rule, ['until' => $booking->localStart()->subDay()->format('Y-m-d'), 'count' => null]), 'is_ended' => true]);
            }
        });

        Audit::log('booking.cancelled', $booking, ['room' => $booking->room->key, 'scope' => $booking->series_id ? $scope : null, 'count' => $targets->count() > 1 ? $targets->count() : null], $actor);
        $this->changed($booking->room_id, 'cancelled', $targets);
        $this->notifier->booking('cancelled', $booking->fresh(['room', 'owner', 'type']), actor: $actor);

        return $targets->count();
    }

    /**
     * Approve or reject a tentative booking (rooms.approve for the room). $scope: "this" or "all" (every tentative
     * occurrence of the series still to come).
     *
     * @return int how many were decided
     */
    public function decide(User $actor, Booking $booking, bool $approve, ?string $note = null, string $scope = 'this'): int
    {
        $booking->loadMissing('room');
        if (! $this->canApprove($actor, $booking)) {
            throw new AuthorizationException(__('rooms.errors.not_allowed'));
        }
        if (! $booking->isTentative()) {
            throw BookingException::of('rooms.errors.not_pending');
        }
        // A series can have occurrences in other rooms (one was moved on its own): only those the actor may decide on count.
        $targets = $booking->series_id && $scope === 'all'
            ? Booking::where('series_id', $booking->series_id)->where('status', Booking::TENTATIVE)->where('ends_at', '>', now())->with('room')->orderBy('starts_at')->get()
                ->filter(fn (Booking $t) => $t->id === $booking->id || $this->canApprove($actor, $t))->values()
            : collect([$booking]);

        DB::transaction(function () use ($targets, $approve, $note, $actor) {
            foreach ($targets as $t) {
                $t->forceFill([
                    'status' => $approve ? Booking::CONFIRMED : Booking::REJECTED, 'decided_by' => $actor->id, 'decided_at' => now(),
                    'decision_note' => $note ? mb_substr(trim($note), 0, 500) : null, 'updated_by' => $actor->id,
                ])->save();
            }
        });

        Audit::log($approve ? 'booking.approved' : 'booking.rejected', $booking, ['room' => $booking->room->key, 'count' => $targets->count() > 1 ? $targets->count() : null], $actor);
        $this->changed($booking->room_id, $approve ? 'approved' : 'rejected', $targets);
        $this->notifier->booking($approve ? 'approved' : 'rejected', $booking->fresh(['room', 'owner', 'type']), $note);

        return $targets->count();
    }

    /**
     * Materialise further occurrences of a repeating booking up to the horizon. Occurrences that clash are skipped.
     *
     * @return int occurrences created
     */
    public function extendSeries(BookingSeries $series): int
    {
        $horizon = Zone::now()->addMonths(self::HORIZON_MONTHS)->format('Y-m-d');
        if ($series->is_ended || $series->generated_until->format('Y-m-d') >= $horizon) {
            return 0;
        }
        $rule = $series->rule;
        $room = $series->room;
        $all = $this->recurrence->dates(CarbonImmutable::createFromFormat('Y-m-d', $series->starts_on->format('Y-m-d'), Zone::tz()), $rule, $horizon);
        $from = $series->generated_until->format('Y-m-d');
        $new = array_values(array_filter($all, fn ($d) => $d > $from));
        $status = $room->requires_approval && ! ($series->owner?->can('rooms.approve', $room)) ? Booking::TENTATIVE : Booking::CONFIRMED;

        $made = DB::transaction(function () use ($series, $room, $new, $status) {
            $this->lock($room->id);
            $made = 0;
            foreach ($new as $day) {
                $s = Zone::utc($day, $series->start_time);
                $e = $s->addMinutes($series->duration_minutes);
                if (Booking::where('room_id', $room->id)->holding()->overlapping($s, $e)->exists()) {
                    continue;
                }
                Booking::create([
                    'room_id' => $room->id, 'user_id' => $series->user_id, 'title' => $series->title, 'description' => $series->description,
                    'starts_at' => $s, 'ends_at' => $e, 'type_id' => $series->type_id, 'status' => $status, 'series_id' => $series->id,
                    'attendees' => $series->attendees, 'created_by' => $series->user_id, 'updated_by' => $series->user_id,
                ]);
                $made++;
            }

            return $made;
        });

        $done = ($rule['until'] ?? null) !== null && $rule['until'] <= $horizon || (($rule['count'] ?? null) !== null && count($all) >= $rule['count']);
        $series->update(['generated_until' => $done ? ($all ? end($all) : $series->generated_until) : $horizon, 'is_ended' => $done]);

        return $made;
    }

    // ── Clashes ────────────────────────────────────────────────────────────────────────

    /**
     * The slots of $pairs that overlap a booking that holds the room. Touching edges are fine.
     *
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $pairs
     * @param  int[]  $ignore  booking ids that do not count (the ones being changed)
     * @return array<int, array{start: CarbonImmutable, end: CarbonImmutable}> the clashing slots of $pairs
     */
    public function clashes(int $roomId, array $pairs, array $ignore = []): array
    {
        if ($pairs === []) {
            return [];
        }
        $min = collect($pairs)->min(fn ($p) => $p[0]);
        $max = collect($pairs)->max(fn ($p) => $p[1]);
        $existing = Booking::where('room_id', $roomId)->holding()->overlapping($min, $max)
            ->when($ignore, fn ($q) => $q->whereNotIn('id', $ignore))->get(['starts_at', 'ends_at']);

        $clashes = [];
        foreach ($pairs as $p) {
            if ($existing->contains(fn ($b) => $b->starts_at < $p[1] && $b->ends_at > $p[0])) {
                $clashes[] = ['start' => $p[0], 'end' => $p[1]];
            }
        }

        return $clashes;
    }

    private function assertFree(int $roomId, array $pairs, array $ignore = []): void
    {
        $clashes = $this->clashes($roomId, $pairs, $ignore);
        if ($clashes === []) {
            return;
        }
        $fmt = fn (array $c) => ['date' => local_dt($c['start'], 'd/m/Y'), 'start' => local_dt($c['start'], 'H:i'), 'end' => local_dt($c['end'], 'H:i')];
        $messages = [__('rooms.errors.clash', $fmt($clashes[0]))];
        if (count($clashes) > 1) {
            $messages[] = __('rooms.errors.clash_more', ['count' => count($clashes) - 1]);
        }

        throw new BookingException($messages, array_map(fn ($c) => ['start' => local_dt($c['start'], 'Y-m-d H:i'), 'end' => local_dt($c['end'], 'Y-m-d H:i')], array_slice($clashes, 0, 5)));
    }

    /**
     * Hold the room for this transaction so two people cannot book the same slot at once. A no-op UPDATE takes the
     * row lock on MySQL and the write lock on SQLite; the check for clashes that follows then sees a settled state.
     */
    public function lock(int $roomId): void
    {
        DB::update('UPDATE rooms SET id = id WHERE id = ?', [$roomId]);
    }

    // ── Input ──────────────────────────────────────────────────────────────────────────

    /**
     * The bookings a change with $scope reaches: the one given, or the series' occurrences from here on. Occurrences
     * the actor may not edit (one can sit in another room, moved on its own) are left alone.
     *
     * @return Collection<int, Booking>
     */
    private function targets(User $actor, Booking $booking, string $scope): Collection
    {
        if (! $booking->series_id || $scope === 'this') {
            return collect([$booking]);
        }
        $query = Booking::where('series_id', $booking->series_id)->holding()->with('room')->orderBy('starts_at');
        $scope === 'following'
            ? $query->where('starts_at', '>=', $booking->starts_at)
            : $query->where(fn ($q) => $q->where('starts_at', '>=', now())->orWhere('id', $booking->id));

        return $query->get()->filter(fn (Booking $t) => $t->id === $booking->id || $this->canEdit($actor, $t))->values();
    }

    private function owner(User $actor, Room $room, array $input): User
    {
        $id = (int) ($input['user_id'] ?? 0);
        if ($id === 0 || $id === $actor->id) {
            return $actor;
        }
        if (! $actor->can('rooms.book_for_others', $room)) {
            throw new AuthorizationException(__('rooms.errors.not_allowed'));
        }
        $owner = User::where('is_active', true)->find($id);
        if (! $owner) {
            throw BookingException::of('rooms.errors.owner_unknown');
        }

        return $owner;
    }

    /** @return array{title: string, description: ?string, attendees: ?int, type: ?BookingType} */
    private function fields(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 160) {
            throw BookingException::of('rooms.errors.title');
        }
        $description = trim((string) ($input['description'] ?? ''));
        if (mb_strlen($description) > 2000) {
            throw BookingException::of('rooms.errors.description');
        }
        $attendees = ($input['attendees'] ?? null) === null || $input['attendees'] === '' ? null : (int) $input['attendees'];
        if ($attendees !== null && ($attendees < 1 || $attendees > 5000)) {
            throw BookingException::of('rooms.errors.attendees');
        }
        $typeId = (int) ($input['type_id'] ?? 0);
        $type = $typeId ? BookingType::find($typeId) : BookingType::orderBy('sort_order')->orderBy('id')->first();
        if ($typeId && ! $type) {
            throw BookingException::of('rooms.errors.type_unknown');
        }

        return ['title' => $title, 'description' => $description !== '' ? $description : null, 'attendees' => $attendees, 'type' => $type];
    }

    /** @return array{0: string, 1: string, 2: string} date, start, end ("2026-12-17", "10:00", "11:30") */
    private function times(array $input): array
    {
        $date = (string) ($input['date'] ?? '');
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw BookingException::of('rooms.errors.date');
        }
        foreach (['start', 'end'] as $key) {
            if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($input[$key] ?? ''))) {
                throw BookingException::of('rooms.errors.time');
            }
        }

        return [$date, $input['start'], $input['end']];
    }

    private function changed(int $roomId, string $action, Collection $bookings): void
    {
        $from = $bookings->min('starts_at');
        $to = $bookings->max('ends_at');
        // The booking is already saved: a push server that is down must never turn that into an error for the person.
        try {
            BookingChanged::dispatch($roomId, $action, $from?->toIso8601String(), $to?->toIso8601String());
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
