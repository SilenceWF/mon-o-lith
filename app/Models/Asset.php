<?php

namespace App\Models;

use App\Auth\DepartmentScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One piece of equipment or one vehicle. Its status is worked out from its loans, never stored. */
class Asset extends Model implements DepartmentScoped
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'out_of_service_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'category_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(AssetLoan::class);
    }

    public function openLoan(): HasOne
    {
        return $this->hasOne(AssetLoan::class)->whereNull('returned_at')->with('holder:id,name');
    }

    /** Department-scoped roles (manager of IT) apply to the items the department looks after. */
    public function scopeDepartmentId(): ?int
    {
        return $this->department_id;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isOutOfService(): bool
    {
        return $this->out_of_service_at !== null;
    }

    public function isVehicle(): bool
    {
        return (bool) $this->category?->isVehicle();
    }
}
