<?php

namespace App\Models;

use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A personal to-do. Always read through its owner (scopeOf): nobody else sees it. */
class Todo extends Model
{
    protected $fillable = ['user_id', 'title', 'notes', 'due_on', 'important', 'done_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'important' => 'boolean', 'done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOf(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('done_at');
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    /** @param  string  $today  local date "Y-m-d" */
    public function isOverdue(string $today): bool
    {
        return ! $this->isDone() && $this->due_on !== null && $this->due_on->format('Y-m-d') < $today;
    }

    public function dueLocal(): ?CarbonImmutable
    {
        return $this->due_on ? CarbonImmutable::createFromFormat('Y-m-d', $this->due_on->format('Y-m-d'), Zone::tz()) : null;
    }
}
