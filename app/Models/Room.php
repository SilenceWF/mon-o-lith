<?php

namespace App\Models;

use App\Auth\DepartmentScoped;
use App\Services\Rooms\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class Room extends Model implements DepartmentScoped
{
    protected $guarded = ['id'];

    protected $hidden = ['display_secret', 'door_token'];

    protected function casts(): array
    {
        return [
            'name' => 'array', 'description' => 'array', 'equipment' => 'array',
            'requires_approval' => 'boolean', 'is_active' => 'boolean', 'display_titles' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Room $room) {
            $room->display_secret ??= Str::random(32);
        });
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(RoomArea::class, 'area_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function blockedTypes(): BelongsToMany
    {
        return $this->belongsToMany(BookingType::class, 'room_blocked_types');
    }

    /** Department-scoped roles (manager of Logistics) apply to the rooms the department owns. */
    public function scopeDepartmentId(): ?int
    {
        return $this->department_id;
    }

    public function label(): string
    {
        return loc($this->name);
    }

    public function blurb(): string
    {
        return loc($this->description);
    }

    public function openMinutes(): int
    {
        return Zone::minutes($this->open_time);
    }

    public function closeMinutes(): int
    {
        return Zone::minutes($this->close_time);
    }

    public function checkinOn(): bool
    {
        return $this->checkin_minutes > 0;
    }

    /** What the QR sticker on the door carries (made the first time it is needed). */
    public function doorToken(): string
    {
        if (blank($this->door_token)) {
            $this->forceFill(['door_token' => Str::lower(Str::random(16))])->saveQuietly();
        }

        return $this->door_token;
    }

    /** A new code: the stickers printed so far stop working. */
    public function rotateDoorToken(): void
    {
        $this->forceFill(['door_token' => Str::lower(Str::random(16))])->save();
    }

    public function doorUrl(): string
    {
        return route('rooms.door', ['token' => $this->doorToken()]);
    }

    public function regenerateDisplaySecret(): void
    {
        $this->forceFill(['display_secret' => Str::random(32)])->save();
    }

    /** The link for the tablet at the door. Signed, and tied to the secret so it can be revoked. */
    public function displayUrl(): string
    {
        return URL::signedRoute('rooms.display', ['room' => $this->id, 'k' => $this->display_secret]);
    }
}
