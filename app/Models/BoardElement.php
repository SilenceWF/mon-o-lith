<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing on a board (a sticky note, a shape, an arrow…). The browser makes `eid`; a deleted one stays as a tombstone until pruned. */
class BoardElement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['x' => 'float', 'y' => 'float', 'w' => 'float', 'h' => 'float', 'z' => 'integer', 'locked' => 'boolean', 'deleted' => 'boolean', 'props' => 'array', 'rev' => 'integer'];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function scopeLive(Builder $q): Builder
    {
        return $q->where('deleted', false);
    }

    /** The shape the browser works with. */
    public function toClient(): array
    {
        return [
            'id' => $this->eid, 'type' => $this->type, 'x' => $this->x, 'y' => $this->y, 'w' => $this->w, 'h' => $this->h,
            'z' => $this->z, 'locked' => $this->locked, 'props' => (object) ($this->props ?? []),
        ];
    }
}
