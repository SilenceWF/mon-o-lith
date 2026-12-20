<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssetCategory extends Model
{
    public const KINDS = ['equipment', 'vehicle'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array'];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'category_id');
    }

    public function label(): string
    {
        return loc($this->name);
    }

    public function isVehicle(): bool
    {
        return $this->kind === 'vehicle';
    }
}
