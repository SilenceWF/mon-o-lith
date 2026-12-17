<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoomArea extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array'];
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class, 'area_id')->orderBy('sort_order')->orderBy('id');
    }

    public function label(): string
    {
        return loc($this->name);
    }
}
