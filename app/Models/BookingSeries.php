<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingSeries extends Model
{
    protected $table = 'booking_series';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rule' => 'array', 'is_ended' => 'boolean', 'starts_on' => 'date:Y-m-d', 'generated_until' => 'date:Y-m-d'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'series_id');
    }
}
