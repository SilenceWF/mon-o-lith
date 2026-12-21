<?php

namespace App\Services\Rooms;

use App\Events\BookingChanged;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Notifications\BookingReleased;
use App\Notifications\CheckInReminder;
use App\Services\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Check-in for rooms that ask for it (Room::checkin_minutes > 0): somebody confirms that the meeting is happening, by scanning the
 * sticker on the door or with one tap, from 10 minutes before the start. If nobody has by the end of the grace period the booking is
 * released: it is cancelled (it says so in the history) and the room is free for whoever needs it. Walk-in: scanning the sticker of a
 * free room books it from now.
 */
class CheckIns
{
    /** How early before the start people may check in. */
    public const EARLY_MINUTES = 10;

    /** Offered lengths of a walk-in booking, in minutes. */
    public const WALK_UP = [30, 60, 90];

    public function __construct(private Bookings $bookings, private Notifier $notifier) {}

    /** The person it is for, who made it, anyone who may book that room (a colleague who gets there first, an assistant). */
    public function canCheckIn(?User $user, Booking $booking): bool
    {
        $booking->loadMissing('room');

        return $user !== null && $user->is_active && ($this->bookings->isOwner($user, $booking) || $this->bookings->canBook($user, $booking->room));
    }

    /** Between EARLY_MINUTES before the start and the end. */
    public function windowOpen(Booking $booking): bool
    {
        return now()->greaterThanOrEqualTo($booking->starts_at->copy()->subMinutes(self::EARLY_MINUTES)) && now()->lessThan($booking->ends_at);
    }

    /** The booking that is on in the room now (or starts within the early window), if any. */
    public function current(Room $room): ?Booking
    {
        return Booking::with('room')->where('room_id', $room->id)->where('status', Booking::CONFIRMED)->whereNull('released_at')
            ->where('starts_at', '<=', now()->addMinutes(self::EARLY_MINUTES))->where('ends_at', '>', now())->orderBy('starts_at')->first();
    }

    /**
     * @throws BookingException when it is too early, too late or not asked for
     * @throws AuthorizationException
     */
    public function checkIn(User $by, Booking $booking): Booking
    {
        $booking->loadMissing('room');
        if (! $this->canCheckIn($by, $booking)) {
            throw new AuthorizationException(__('rooms.errors.not_allowed'));
        }
        if ($booking->isCheckedIn()) {
            return $booking; // somebody else was quicker: nothing to do
        }
        if ($booking->wasReleased() || $booking->status !== Booking::CONFIRMED) {
            throw BookingException::of($booking->wasReleased() ? 'rooms.checkin.errors.released' : 'rooms.checkin.errors.not_confirmed');
        }
        if (! $this->windowOpen($booking)) {
            throw BookingException::of(now()->lessThan($booking->starts_at) ? 'rooms.checkin.errors.too_early' : 'rooms.checkin.errors.ended', ['minutes' => self::EARLY_MINUTES]);
        }
        $booking->forceFill(['checked_in_at' => now(), 'checked_in_by' => $by->id])->save();
        Audit::log('booking.checked_in', $booking, ['room' => $booking->room->key], $by);
        $this->changed($booking, 'checked_in');

        return $booking;
    }

    /** Minutes the room is free from now: until the next booking or closing time. 0 when it is busy or closed. */
    public function freeMinutes(Room $room): int
    {
        $now = now();
        $local = Zone::local($now);
        $minute = $local->hour * 60 + $local->minute;
        if ($minute < $room->openMinutes() || $minute >= $room->closeMinutes()) {
            return 0;
        }
        if (Booking::holding()->where('room_id', $room->id)->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->exists()) {
            return 0;
        }
        $closing = Zone::utc($local->format('Y-m-d'), Zone::hhmm($room->closeMinutes()));
        $next = Booking::holding()->where('room_id', $room->id)->where('starts_at', '>', $now)->orderBy('starts_at')->value('starts_at');
        $until = $next ? CarbonImmutable::parse($next, 'UTC')->min($closing) : $closing;

        return max(0, (int) floor($now->diffInMinutes($until, false)));
    }

    /**
     * The walk-in lengths this room can offer right now (empty: busy, closed, or it needs notice).
     *
     * @return int[]
     */
    public function walkUpOptions(Room $room, ?User $user = null): array
    {
        if ($room->min_notice_minutes > 0 && ! ($user && $user->can('rooms.manage', $room))) {
            return [];
        }
        $free = $this->freeMinutes($room);
        $slot = max(5, (int) $room->slot_minutes);
        $cap = $room->max_duration_minutes ? min($free, (int) $room->max_duration_minutes) : $free;
        $options = array_values(array_filter(self::WALK_UP, fn ($m) => $m <= $cap && $m % $slot === 0));
        if ($options === [] && $cap >= $slot) {
            $options = [intdiv($cap, $slot) * $slot];
        }

        return $options;
    }

    /** Book the room from now for $minutes and check in. @throws BookingException */
    public function walkUp(User $by, Room $room, int $minutes): Booking
    {
        if (! in_array($minutes, $this->walkUpOptions($room, $by), true)) {
            throw BookingException::of('rooms.checkin.errors.walk_up_unavailable');
        }
        $local = Zone::now();
        $slot = max(5, (int) $room->slot_minutes);
        $start = $local->setTime($local->hour, intdiv($local->minute, $slot) * $slot);
        $created = $this->bookings->create($by, [
            'room_id' => $room->id, 'title' => __('rooms.checkin.walk_up_title'), 'date' => $start->format('Y-m-d'),
            'start' => $start->format('H:i'), 'end' => $start->addMinutes($minutes)->format('H:i'),
        ])->first();
        $created->forceFill(['checked_in_at' => now(), 'checked_in_by' => $by->id])->save();
        Audit::log('booking.checked_in', $created, ['room' => $room->key, 'walk_up' => true], $by);

        return $created;
    }

    /** What the scheduler does every minute: remind, then release. @return array{reminded: int, released: int} */
    public function runDue(): array
    {
        $result = ['reminded' => 0, 'released' => 0];
        $now = now();
        $due = Booking::with(['room', 'owner'])->where('status', Booking::CONFIRMED)->whereNull('checked_in_at')->whereNull('released_at')
            ->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->whereHas('room', fn ($q) => $q->where('checkin_minutes', '>', 0))->orderBy('starts_at')->get();
        foreach ($due as $booking) {
            $deadline = $booking->checkInDeadline();
            if ($deadline === null) {
                continue;
            }
            if ($deadline->lessThanOrEqualTo($now)) {
                $this->release($booking);
                $result['released']++;
            } elseif ($booking->checkin_reminded_at === null) {
                $this->remind($booking, $deadline);
                $result['reminded']++;
            }
        }

        return $result;
    }

    /** Cancel because nobody came; the room is free again. */
    public function release(Booking $booking): void
    {
        $booking->loadMissing('room', 'owner');
        DB::transaction(function () use ($booking) {
            $booking->forceFill(['status' => Booking::CANCELLED, 'released_at' => now(), 'series_exception' => $booking->series_id !== null || (bool) $booking->series_exception])->save();
        });
        Audit::log('booking.released', $booking, ['room' => $booking->room->key, 'minutes' => $booking->room->checkin_minutes]);
        $this->changed($booking, 'released');
        if ($booking->owner && $booking->owner->is_active) {
            $booking->owner->notify(new BookingReleased($booking));
        }
        $this->notifier->booking('cancelled', $booking->fresh(['room', 'owner', 'type']), __('rooms.checkin.released_note', ['minutes' => $booking->room->checkin_minutes]));
    }

    private function remind(Booking $booking, CarbonImmutable $deadline): void
    {
        $booking->forceFill(['checkin_reminded_at' => now()])->saveQuietly();
        if ($booking->owner && $booking->owner->is_active) {
            $booking->owner->notify(new CheckInReminder($booking, $deadline));
        }
    }

    private function changed(Booking $booking, string $action): void
    {
        try {
            BookingChanged::dispatch($booking->room_id, $action, $booking->starts_at?->toIso8601String(), $booking->ends_at?->toIso8601String());
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return Collection<int, Booking> the bookings of a person that are on now or soon and could be checked in */
    public function waitingFor(User $user): Collection
    {
        return Booking::with('room')->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('created_by', $user->id))->where('status', Booking::CONFIRMED)
            ->whereNull('checked_in_at')->whereNull('released_at')->where('starts_at', '<=', now()->addMinutes(self::EARLY_MINUTES))->where('ends_at', '>', now())
            ->whereHas('room', fn ($q) => $q->where('checkin_minutes', '>', 0))->orderBy('starts_at')->get();
    }
}
