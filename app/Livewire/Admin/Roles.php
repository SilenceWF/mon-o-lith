<?php

namespace App\Livewire\Admin;

use App\Auth\Permissions;
use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Livewire\Admin\Concerns\HasTranslatableNames;
use App\Livewire\Admin\Concerns\ValidatesAdminForms;
use App\Models\Department;
use App\Models\Role;
use App\Services\Audit;
use App\Services\Roles as RoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Roles and permissions. The administrator role is built in and holds everything (read-only here);
 * the other built-in roles can be adjusted but not deleted; custom roles can be created, changed and
 * deleted (once nobody holds them). The wildcard is never available to a custom role.
 *
 * `roles.manage` is a powerful permission: whoever holds it can change what any role (including their own) may do.
 */
class Roles extends Component
{
    use AuthorizesAdmin, HasTranslatableNames, ValidatesAdminForms;

    public bool $editing = false;

    /** null while creating. */
    #[Locked]
    public ?int $editId = null;

    #[Locked]
    public bool $isAdminRole = false;

    #[Locked]
    public bool $isSystem = false;

    public string $key = '';

    /** @var array<string, string> */
    public array $names = [];

    /** @var array<string, string> */
    public array $descriptions = [];

    public string $color = '#64748B';

    /** @var string[] permissions ticked in the matrix */
    public array $selected = [];

    public function create(): void
    {
        $this->allow('roles.manage');
        $this->resetEditor();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->allow('roles.manage');
        $role = Role::findOrFail($id);

        $this->resetEditor();
        $this->editId = $role->id;
        $this->isAdminRole = $role->isAdmin();
        $this->isSystem = $role->is_system;
        $this->key = $role->key;
        $this->names = $this->textsFrom($role->name);
        $this->descriptions = $this->textsFrom($role->description);
        $this->color = $role->color;
        $this->selected = $role->isAdmin() ? Permissions::all() : $role->permissions();
        $this->editing = true;
    }

    public function close(): void
    {
        $this->editing = false;
        $this->resetEditor();
    }

    /** Tick or untick a whole group of the matrix. */
    public function toggleGroup(string $group): void
    {
        $this->allow('roles.manage');
        abort_if($this->isAdminRole, 403);
        $permissions = Permissions::groups()[$group] ?? [];

        $all = array_diff($permissions, $this->selected) === [];
        $this->selected = $all
            ? array_values(array_diff($this->selected, $permissions))
            : array_values(array_unique(array_merge($this->selected, $permissions)));
    }

    public function save(): void
    {
        $this->allow('roles.manage');
        $role = $this->editId ? Role::findOrFail($this->editId) : new Role;

        $names = $this->packTexts($this->names);
        if ($names === []) {
            $this->addError('names', __('directory.validation.name_needed'));

            return;
        }
        if (! $role->exists && $this->key === '') {
            $this->key = $this->uniqueKey($this->keyFrom($names), fn ($k) => Role::where('key', $k)->exists() || isset(RoleService::SYSTEM[$k]));
        }

        $this->validate([
            'key' => $role->exists ? 'nullable' : ['required', 'regex:/^[a-z0-9_-]+$/', 'max:60', 'unique:roles,key', Rule::notIn(array_keys(RoleService::SYSTEM))],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'selected' => 'array',
            'selected.*' => ['string', Rule::in(Permissions::all())],
        ], $this->formMessages(), ['key' => __('admin.departments.key'), 'color' => __('admin.departments.color')]);

        $before = $role->exists ? ['name' => $role->name, 'description' => $role->description, 'color' => $role->color] : null;
        $values = ['name' => $names, 'description' => $this->packTexts($this->descriptions) ?: null, 'color' => strtoupper($this->color)];

        DB::transaction(function () use (&$role, $values) {
            if ($role->exists) {
                $role->update($values);
            } else {
                $role = Role::create($values + [
                    'key' => $this->key, 'is_system' => false, 'sort_order' => max(100, (int) Role::max('sort_order')) + 1,
                ]);
            }
        });

        $permissionChange = null;
        if (! $role->isAdmin()) {
            $had = $role->permissions();
            $role->setPermissions($this->selected);
            $now = $role->permissions();
            $permissionChange = ['added' => array_values(array_diff($now, $had)), 'removed' => array_values(array_diff($had, $now))];
        }

        Audit::log($before ? 'role.updated' : 'role.created', $role, $before
            ? ['key' => $role->key, 'before' => $before, 'after' => $values]
            : ['key' => $role->key, 'name' => $names, 'permissions' => $role->permissions()]);
        if ($before && $permissionChange && ($permissionChange['added'] || $permissionChange['removed'])) {
            Audit::log('role.permissions_changed', $role, ['key' => $role->key] + $permissionChange);
        }

        $this->notify(__('directory.roles.saved', ['name' => $role->label()]));
        $this->close();
    }

    public function delete(): void
    {
        $this->allow('roles.manage');
        $role = Role::findOrFail($this->editId);

        if ($role->is_system) {
            $this->addError('delete', __('directory.roles.system_cannot_delete'));

            return;
        }
        if ($reasons = $this->blockers($role)) {
            $this->addError('delete', implode(' ', $reasons));

            return;
        }

        $name = $role->label();
        Audit::log('role.deleted', $role, ['key' => $role->key, 'name' => $role->name, 'permissions' => $role->permissions()]);
        $role->delete();

        $this->notify(__('directory.roles.deleted', ['name' => $name]));
        $this->close();
    }

    /** @return string[] */
    private function blockers(Role $role): array
    {
        $reasons = [];
        if (($n = $role->users()->count()) > 0) {
            $reasons[] = trans_choice('directory.roles.blocked_people', $n, ['count' => $n]);
        }
        if (($n = DB::table('entra_mappings')->where('role_id', $role->id)->count()) > 0) {
            $reasons[] = trans_choice('directory.roles.blocked_mappings', $n, ['count' => $n]);
        }

        return $reasons;
    }

    private function resetEditor(): void
    {
        $this->reset(['editId', 'isAdminRole', 'isSystem', 'key', 'selected']);
        $this->color = '#64748B';
        $this->names = $this->emptyTexts();
        $this->descriptions = $this->emptyTexts();
        $this->resetErrorBag();
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('roles.manage'), 403);

        $editing = $this->editId ? Role::find($this->editId) : null;

        return view('livewire.admin.roles', [
            'roles' => Role::withCount('users')->with('grants')->orderBy('sort_order')->orderBy('id')->get(),
            'groups' => Permissions::groups(),
            'languages' => $this->languages(),
            'departments' => Department::pluck('color', 'id'),
            'holders' => $editing ? $editing->users()->orderBy('name')->limit(30)->get() : collect(),
            'holderTotal' => $editing ? $editing->users()->count() : 0,
            'blockers' => $editing && ! $editing->is_system ? $this->blockers($editing) : [],
            'departmentLabels' => Department::orderBy('sort_order')->get()->keyBy('id'),
        ])->title(__('admin.nav.roles'));
    }
}
