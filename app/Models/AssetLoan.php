<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetLoan extends Model
{
    /** Fuel levels, fullest first. */
    public const FUEL = ['full', 'three_quarters', 'half', 'quarter', 'empty'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['taken_at' => 'datetime', 'expected_return_at' => 'datetime', 'returned_at' => 'datetime', 'overdue_notified_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function returnRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_recorded_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('returned_at');
    }

    public function isOpen(): bool
    {
        return $this->returned_at === null;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->expected_return_at !== null && $this->expected_return_at->isPast();
    }
}
