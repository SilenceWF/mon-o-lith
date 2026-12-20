<?php

namespace App\Models;

use App\Auth\DepartmentScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A whiteboard: personal, a department's, or the whole company's. Who may do what is decided by App\Services\Boards\BoardAccess. */
class Board extends Model implements DepartmentScoped
{
    public const PERSONAL = 'personal';

    public const DEPARTMENT = 'department';

    public const EVERYONE = 'everyone';

    public const SCOPES = [self::PERSONAL, self::DEPARTMENT, self::EVERYONE];

    public const SURFACES = ['dots', 'grid', 'lines', 'plain'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['members_can_edit' => 'boolean', 'pinned' => 'boolean', 'rev' => 'integer', 'floor' => 'integer', 'archived_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function elements(): HasMany
    {
        return $this->hasMany(BoardElement::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(BoardMember::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** Department-scoped roles (a department's own "boards.manage") apply to that department's boards only. */
    public function scopeDepartmentId(): ?int
    {
        return $this->scope === self::DEPARTMENT ? $this->department_id : null;
    }

    public function dir(): string
    {
        return storage_path('app/private/boards/'.$this->getKey());
    }
}
