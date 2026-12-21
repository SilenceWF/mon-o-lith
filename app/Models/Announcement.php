<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A short notice shown as a banner under the header. */
class Announcement extends Model
{
    public const LEVELS = ['info', 'warning', 'urgent'];

    public const ALL = 'all';

    public const DEPARTMENTS = 'departments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'title' => 'array', 'body' => 'array', 'dismissible' => 'boolean', 'notify' => 'boolean',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'notified_at' => 'datetime',
        ];
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'announcement_departments');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** On now: started (or no start) and not yet over. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function heading(): string
    {
        return loc($this->title);
    }

    public function text(): string
    {
        return loc($this->body);
    }

    public function state(): string
    {
        return match (true) {
            $this->ends_at !== null && $this->ends_at->isPast() => 'past',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'scheduled',
            default => 'live',
        };
    }

    /** A link that stays on this Hub (/path) or goes to an https address. */
    public static function safeUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') || preg_match('~^https://[^\s]+$~i', $url) ? $url : null;
    }
}
