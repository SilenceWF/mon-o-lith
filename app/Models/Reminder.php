<?php

namespace App\Models;

use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A personal reminder (see the migration for how "due" works). */
class Reminder extends Model
{
    public const REPEATS = ['daily', 'weekdays', 'weekly', 'monthly'];

    protected $fillable = ['user_id', 'title', 'notes', 'remind_at', 'repeat', 'send_email', 'fired_at'];

    protected function casts(): array
    {
        return ['remind_at' => 'datetime', 'fired_at' => 'datetime', 'send_email' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOf(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /** Remind time has passed and it has not been delivered for that time yet. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->where('remind_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('fired_at')->orWhereColumn('fired_at', '<', 'remind_at'));
    }

    /** Still to come: its time has not passed (a repeating one always has a next time). */
    public function scopeComing(Builder $query): Builder
    {
        return $query->where('remind_at', '>', now());
    }

    public function isSent(): bool
    {
        return $this->fired_at !== null && $this->fired_at >= $this->remind_at && ! $this->remind_at->isFuture();
    }

    public function localAt(): CarbonImmutable
    {
        return Zone::local($this->remind_at);
    }
}
