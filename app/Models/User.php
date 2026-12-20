<?php

namespace App\Models;

use App\Auth\DepartmentScoped;
use App\Auth\Permissions;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable implements HasLocalePreference
{
    use Notifiable;

    public const THEMES = ['system', 'light', 'dark'];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    /** @var array{all: bool, global: array<string, true>, scoped: array<int, array<string, true>>}|null */
    private ?array $grantCache = null;

    protected static function booted(): void
    {
        // Remember since when someone has had no access: their personal data is kept for a limited time after that (see App\Support\Privacy).
        static::saving(function (User $user) {
            if ($user->isDirty('is_active')) {
                $user->deactivated_at = $user->is_active ? null : ($user->deactivated_at ?? now());
            }
        });

        // Deactivating someone ends every session they have and invalidates their "remember me" cookie.
        static::updated(function (User $user) {
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                DB::table('sessions')->where('user_id', $user->getKey())->delete();
                $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'preferences' => 'array',
            'last_login_at' => 'datetime',
            'deactivated_by_sync_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'anonymised_at' => 'datetime',
        ];
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)->withPivot('is_lead')->withTimestamps()->orderBy('sort_order');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot('department_id')->withTimestamps()->orderBy('sort_order');
    }

    // ── Permissions ──────────────────────────────────────────────────────────────

    /**
     * Does this person hold the permission? Without a scope only roles held for the whole company
     * count. With a department (or a record owned by one) roles held for that department count too.
     */
    public function hasPermission(string $permission, Department|DepartmentScoped|int|null $scope = null): bool
    {
        $grants = $this->grants();
        if ($grants['all']) {
            return true;
        }
        if (isset($grants['global'][$permission])) {
            return true;
        }

        $departmentId = match (true) {
            $scope instanceof Department => $scope->id,
            $scope instanceof DepartmentScoped => $scope->scopeDepartmentId(),
            default => $scope,
        };

        return $departmentId !== null && isset($grants['scoped'][$departmentId][$permission]);
    }

    /** Holds the permission for the whole company or for at least one department (to show a menu entry). */
    public function hasPermissionAnywhere(string $permission): bool
    {
        $grants = $this->grants();
        if ($grants['all'] || isset($grants['global'][$permission])) {
            return true;
        }
        foreach ($grants['scoped'] as $set) {
            if (isset($set[$permission])) {
                return true;
            }
        }

        return false;
    }

    /** @return int[] departments for which the permission is held through a department-scoped role */
    public function departmentIdsWith(string $permission): array
    {
        $ids = [];
        foreach ($this->grants()['scoped'] as $departmentId => $set) {
            if (isset($set[$permission])) {
                $ids[] = $departmentId;
            }
        }

        return $ids;
    }

    /** The administrator: holds every permission. */
    public function isAdmin(): bool
    {
        return $this->grants()['all'];
    }

    public function hasRole(string ...$keys): bool
    {
        return $this->roles->contains(fn (Role $r) => in_array($r->key, $keys, true));
    }

    /** Give a role (object, key or id), for the whole company or one department. Idempotent. */
    public function assignRole(Role|string|int $role, Department|int|null $department = null): void
    {
        $role = match (true) {
            $role instanceof Role => $role,
            is_int($role) => Role::findOrFail($role),
            default => Role::where('key', $role)->firstOrFail(),
        };
        $departmentId = $department instanceof Department ? $department->id : $department;

        $exists = $this->roles()->wherePivot('role_id', $role->id)
            ->wherePivot('department_id', $departmentId)->exists();
        if (! $exists) {
            $this->roles()->attach($role->id, ['department_id' => $departmentId]);
        }
        $this->forgetGrants();
    }

    /**
     * Replace every role assignment.
     *
     * @param  array<int, array{role: Role|string|int, department?: Department|int|null}>  $assignments
     */
    public function syncAssignments(array $assignments): void
    {
        $this->roles()->detach();
        foreach ($assignments as $a) {
            $this->assignRole($a['role'], $a['department'] ?? null);
        }
        $this->forgetGrants();
    }

    public function forgetGrants(): void
    {
        $this->grantCache = null;
        $this->unsetRelation('roles');
    }

    /** @return array{all: bool, global: array<string, true>, scoped: array<int, array<string, true>>} */
    private function grants(): array
    {
        if ($this->grantCache !== null) {
            return $this->grantCache;
        }

        $cache = ['all' => false, 'global' => [], 'scoped' => []];
        if (! $this->is_active) {
            return $this->grantCache = $cache; // a deactivated person holds nothing, whatever roles they still have
        }
        $rows = DB::table('role_user')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'role_user.role_id')
            ->where('role_user.user_id', $this->getKey())
            ->get(['role_permissions.permission', 'role_user.department_id']);

        foreach ($rows as $row) {
            foreach (Permissions::expand($row->permission) as $permission) {
                if ($row->department_id === null) {
                    if ($permission === Permissions::ALL) {
                        $cache['all'] = true;
                    } else {
                        $cache['global'][$permission] = true;
                    }
                } elseif ($permission !== Permissions::ALL) {
                    $cache['scoped'][(int) $row->department_id][$permission] = true;
                }
            }
        }

        return $this->grantCache = $cache;
    }

    // ── Everything else ──────────────────────────────────────────────────────────

    /** @return int[] */
    public function departmentIds(): array
    {
        return $this->relationLoaded('departments')
            ? $this->departments->pluck('id')->all()
            : $this->departments()->pluck('departments.id')->all();
    }

    public function isAnonymised(): bool
    {
        return $this->anonymised_at !== null;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '?', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    public function pref(string $key, mixed $default = null): mixed
    {
        return Arr::get((array) $this->preferences, $key, $default);
    }

    /** Store one personal choice (dot notation). Pass null to clear it. */
    public function setPref(string $key, mixed $value): void
    {
        $prefs = (array) $this->preferences;
        $value === null ? Arr::forget($prefs, $key) : Arr::set($prefs, $key, $value);
        $this->forceFill(['preferences' => $prefs ?: null])->save();
    }

    /** Emails are written in the language the person chose, else the company default. */
    public function preferredLocale(): string
    {
        return $this->locale ?: (string) setting('default_locale', config('app.locale'));
    }
}
