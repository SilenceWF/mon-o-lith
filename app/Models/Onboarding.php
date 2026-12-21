<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A new starter's checklist. See App\Services\Onboarding\Onboardings. */
class Onboarding extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'completed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OnboardingItem::class)->orderBy('due_on')->orderBy('sort')->orderBy('id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('completed_at');
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }
}
