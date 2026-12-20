<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone expected at the front desk. Personal data: see App\Modules\Visitors\PurgeVisitorsCommand. */
class Visitor extends Model
{
    public const EXPECTED = 'expected';

    public const ARRIVED = 'arrived';

    public const LEFT = 'left';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expected_on' => 'date:Y-m-d', 'arrived_at' => 'datetime', 'left_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function status(): string
    {
        return match (true) {
            $this->cancelled_at !== null => self::CANCELLED,
            $this->left_at !== null => self::LEFT,
            $this->arrived_at !== null => self::ARRIVED,
            default => self::EXPECTED,
        };
    }

    /** @param  string  $date  local date "Y-m-d" */
    public function scopeOnDay(Builder $query, string $date): Builder
    {
        return $query->whereDate('expected_on', $date);
    }

    public function scopeHostedBy(Builder $query, User $user): Builder
    {
        return $query->where('host_id', $user->id);
    }

    /** Not cancelled. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    /** Orders a day: by the time they are expected (no time last), then by name. */
    public function scopeInDayOrder(Builder $query): Builder
    {
        return $query->orderByRaw('expected_time is null, expected_time')->orderBy('name');
    }
}
