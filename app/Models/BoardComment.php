<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A comment pinned to a spot on a board (the first of a thread), or a reply to one (it has a parent and no spot of its own). */
class BoardComment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['x' => 'float', 'y' => 'float', 'resolved_at' => 'datetime'];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }
}
