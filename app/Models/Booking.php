<?php

namespace App\Models;

use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    public const CONFIRMED = 'confirmed';

    public const TENTATIVE = 'tentative';

    public const CANCELLED = 'cancelled';

    public const REJECTED = 'rejected';

    /** Statuses that hold the room. */
    public const HOLDING = [self::CONFIRMED, self::TENTATIVE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'decided_at' => 'datetime', 'checked_in_at' => 'datetime', 'checkin_reminded_at' => 'datetime', 'released_at' => 'datetime',
            'series_exception' => 'boolean',
        ];
    }

    /** Bookings that hold the room (not cancelled, not rejected). */
    public function scopeHolding(Builder $q): Builder
    {
        return $q->whereIn('status', self::HOLDING);
    }

    /** Overlapping [start, end): touching edges (end == start) do not overlap. */
    public function scopeOverlapping(Builder $q, mixed $start, mixed $end): Builder
    {
        $utc = fn (mixed $v) => CarbonImmutable::parse($v)->utc()->format('Y-m-d H:i:s');

        return $q->where('starts_at', '<', $utc($end))->where('ends_at', '>', $utc($start));
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(BookingType::class, 'type_id');
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(BookingSeries::class, 'series_id');
    }

    public function isTentative(): bool
    {
        return $this->status === self::TENTATIVE;
    }

    public function isCheckedIn(): bool
    {
        return $this->checked_in_at !== null;
    }

    public function wasReleased(): bool
    {
        return $this->released_at !== null;
    }

    /**
     * Until when someone has to check in (the room's grace period after the start; a booking made late counts from when it was made),
     * or null when this booking is not asked to. Only confirmed bookings in rooms with check-in on are.
     */
    public function checkInDeadline(): ?CarbonImmutable
    {
        $room = $this->room;
        if (! $room || ! $room->checkinOn() || $this->status !== self::CONFIRMED || $this->checked_in_at !== null || $this->released_at !== null) {
            return null;
        }
        $from = $this->created_at && $this->created_at->greaterThan($this->starts_at) ? $this->created_at : $this->starts_at;

        return CarbonImmutable::instance($from)->addMinutes($room->checkin_minutes);
    }

    public function isRecurring(): bool
    {
        return $this->series_id !== null;
    }

    public function localStart(): CarbonImmutable
    {
        return Zone::local($this->starts_at);
    }

    public function localEnd(): CarbonImmutable
    {
        return Zone::local($this->ends_at);
    }

    public function durationMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at);
    }

    public function hasEnded(): bool
    {
        return $this->ends_at->isPast();
    }
}
