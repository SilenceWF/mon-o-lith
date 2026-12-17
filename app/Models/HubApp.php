<?php

namespace App\Models;

use App\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A launcher tile: a native module, a link to another app, or a "coming soon" placeholder. */
class HubApp extends Model
{
    public const KINDS = ['native', 'link', 'soon'];

    public const VISIBILITY = ['public', 'auth', 'permission'];

    protected $table = 'apps';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array', 'description' => 'array', 'is_enabled' => 'boolean'];
    }

    public function scopeEnabled(Builder $q): Builder
    {
        return $q->where('is_enabled', true);
    }

    public function label(): string
    {
        return loc($this->name);
    }

    public function blurb(): string
    {
        return loc($this->description);
    }

    /** May this person (or a visitor, when null) see the tile? */
    public function visibleTo(?User $user): bool
    {
        if (! $this->is_enabled) {
            return false;
        }

        return match ($this->visibility) {
            'public' => true,
            'permission' => $user?->is_active && $this->permission && $user->hasPermissionAnywhere($this->permission),
            default => (bool) $user?->is_active,
        };
    }

    /** Where the tile leads; null for "coming soon". */
    public function href(): ?string
    {
        if ($this->kind === 'soon') {
            return null;
        }
        if ($this->kind === 'native') {
            $route = app(ModuleRegistry::class)->find($this->key)?->homeRoute();

            return $route ? route($route) : null;
        }

        return $this->url ?: null;
    }

    /** Native tiles navigate inside the one-page app; links open the other application. */
    public function isInternal(): bool
    {
        return $this->kind === 'native';
    }
}
