<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Something waits for you in that app": a title, maybe a date and a link. */
class AppAlert extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['title' => 'array', 'due_on' => 'date:Y-m-d', 'dismissed_on' => 'date:Y-m-d', 'expires_at' => 'datetime'];
    }

    public function app(): BelongsTo
    {
        return $this->belongsTo(ConnectedApp::class, 'app_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeCurrent(Builder $q): Builder
    {
        return $q->where('expires_at', '>', now())->whereHas('app', fn ($a) => $a->where('enabled', true));
    }

    public function heading(): string
    {
        return loc($this->title);
    }

    public function isOverdue(string $today): bool
    {
        return $this->due_on !== null && $this->due_on->format('Y-m-d') < $today;
    }
}
