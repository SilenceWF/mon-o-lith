<?php

namespace App\Models;

use App\Auth\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Role extends Model
{
    public const ADMIN = 'admin';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array', 'description' => 'array', 'is_system' => 'boolean'];
    }

    /** Keys of existing roles; empty when the database is not set up yet (e.g. validating a pack). */
    public static function existingKeys(): array
    {
        try {
            return Schema::hasTable('roles') ? static::query()->pluck('key')->all() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('department_id')->withTimestamps();
    }

    public function grants(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function label(): string
    {
        return loc($this->name);
    }

    /** @return string[] */
    public function permissions(): array
    {
        return $this->grants()->pluck('permission')->all();
    }

    /**
     * Replace the permissions this role grants. Unknown strings are ignored, and only the
     * administrator role may hold the wildcard.
     *
     * @param  string[]  $permissions
     */
    public function setPermissions(array $permissions): void
    {
        $allowed = $this->key === self::ADMIN ? [Permissions::ALL] : Permissions::all();
        $permissions = array_values(array_unique(array_intersect($permissions, $allowed)));

        $this->grants()->whereNotIn('permission', $permissions)->delete();
        foreach ($permissions as $permission) {
            $this->grants()->firstOrCreate(['permission' => $permission]);
        }
    }

    public function isAdmin(): bool
    {
        return $this->key === self::ADMIN;
    }
}
