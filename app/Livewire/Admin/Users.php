<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Livewire\Admin\Concerns\ValidatesAdminForms;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use App\Services\Privacy\Offboarding;
use App\Services\Roles;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * People: who has access, with which roles and in which departments.
 *
 * `users.view` opens the list and the (read-only) details; `users.manage` edits. People are never
 * deleted (their history stays); they are deactivated. Administrators are protected: only an
 * administrator may touch one, nobody can lock themselves out, and the last administrator stays.
 */
class Users extends Component
{
    use AuthorizesAdmin, ValidatesAdminForms, WithPagination;

    public const PER_PAGE = 20;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'role')]
    public string $roleFilter = '';

    #[Url(as: 'dept')]
    public string $departmentFilter = '';

    /** active | inactive | all */
    #[Url(as: 'status')]
    public string $status = 'active';

    // ── The editor (drawer) ──────────────────────────────────────────────────────────
    public bool $editing = false;

    /** null while creating. */
    #[Locked]
    public ?int $editId = null;

    /** Set by the server when opening: no permission to change, or the person is an administrator and you are not. */
    #[Locked]
    public bool $readOnly = false;

    public string $name = '';

    public string $email = '';

    public string $jobTitle = '';

    public string $password = '';

    public bool $isActive = true;

    /** @var array<int, array{department: string, lead: bool}> */
    public array $departmentRows = [];

    /** @var array<int, array{role: string, department: string}> department '' = whole company */
    public array $roleRows = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDepartmentFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->status = in_array($this->status, ['active', 'inactive', 'all'], true) ? $this->status : 'active';
        $this->resetPage();
    }

    // ── Opening and closing the editor ───────────────────────────────────────────────

    public function create(): void
    {
        $this->allow('users.manage');
        $this->resetEditor();
        $this->readOnly = false;
        $employee = Role::where('key', Roles::DEFAULT)->value('id');
        $this->roleRows = $employee ? [['role' => (string) $employee, 'department' => '']] : [];
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->allow('users.view');
        $user = User::with(['roles', 'departments'])->findOrFail($id);

        $this->resetEditor();
        $this->editId = $user->id;
        $this->name = $user->name;
        $this->email = (string) $user->email;
        $this->jobTitle = (string) $user->job_title;
        $this->isActive = $user->is_active;
        $this->departmentRows = $user->departments->map(fn (Department $d) => ['department' => (string) $d->id, 'lead' => (bool) $d->pivot->is_lead])->all();
        $this->roleRows = $user->roles->map(fn (Role $r) => ['role' => (string) $r->id, 'department' => (string) ($r->pivot->department_id ?? '')])->all();
        $this->readOnly = ! auth()->user()->can('users.manage') || ($user->isAdmin() && ! auth()->user()->isAdmin());
        $this->editing = true;
    }

    public function close(): void
    {
        $this->editing = false;
        $this->resetEditor();
    }

    public function addRole(): void
    {
        $this->allow('users.manage');
        $this->roleRows[] = ['role' => '', 'department' => ''];
    }

    public function removeRole(int $index): void
    {
        $this->allow('users.manage');
        unset($this->roleRows[$index]);
        $this->roleRows = array_values($this->roleRows);
    }

    public function addDepartment(): void
    {
        $this->allow('users.manage');
        $this->departmentRows[] = ['department' => '', 'lead' => false];
    }

    public function removeDepartment(int $index): void
    {
        $this->allow('users.manage');
        unset($this->departmentRows[$index]);
        $this->departmentRows = array_values($this->departmentRows);
    }

    // ── Saving ───────────────────────────────────────────────────────────────────────

    public function save(Roles $roles): void
    {
        $this->allow('users.manage');
        $actor = auth()->user();
        $user = $this->editId ? User::with(['roles', 'departments'])->findOrFail($this->editId) : new User;

        $this->name = trim($this->name);
        $this->email = Str::lower(trim($this->email));
        $this->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', 'unique:users,email'.($user->exists ? ','.$user->id : '')],
            'jobTitle' => 'nullable|string|max:255',
            'password' => 'nullable|string|min:8|max:200',
            'departmentRows' => 'array',
            'departmentRows.*.department' => 'required|integer|exists:departments,id|distinct',
            'roleRows' => 'required|array|min:1',
            'roleRows.*.role' => 'required|integer|exists:roles,id',
            'roleRows.*.department' => 'nullable|integer|exists:departments,id',
        ], $this->formMessages() + [
            'roleRows.required' => __('directory.users.role_required'),
            'roleRows.min.array' => __('directory.users.role_required'),
        ], $this->attributeNames());

        $assignments = $this->assignments();
        if ($assignments === null) {
            return;
        }
        $adminId = Role::where('key', Role::ADMIN)->value('id');
        $willBeAdmin = collect($assignments)->contains(fn ($a) => $a['role'] === $adminId);

        if ($message = $this->refusal($user, $actor, $willBeAdmin, $this->isActive, $roles)) {
            $this->addError('roleRows', $message);

            return;
        }

        $before = $user->exists ? $this->snapshot($user) : null;
        $wasActive = $user->exists ? $user->is_active : true;

        DB::transaction(function () use ($user, $assignments) {
            $user->fill([
                'name' => $this->name,
                'email' => $this->email,
                'job_title' => $this->jobTitle !== '' ? $this->jobTitle : null,
                'is_active' => $this->isActive,
            ]);
            if ($this->isActive) {
                $user->deactivated_by_sync_at = null; // an administrator's decision replaces the sync's
            }
            if ($this->password !== '' && config('portal.local_auth')) {
                $user->password = $this->password;
            }
            $user->save();

            $user->departments()->sync(collect($this->departmentRows)->mapWithKeys(
                fn ($row) => [(int) $row['department'] => ['is_lead' => (bool) $row['lead']]],
            )->all());
            $user->syncAssignments($assignments);
        });

        $user->load(['roles', 'departments']);
        $this->audit($user, $before, $wasActive, $this->password !== '' && config('portal.local_auth'));

        $this->notify($before ? __('directory.users.saved', ['name' => $user->name]) : __('admin.users.created', ['name' => $user->name]));
        $this->close();
    }

    /** Deactivate or reactivate from the list. */
    public function toggleActive(Roles $roles, int $id): void
    {
        $this->allow('users.manage');
        $actor = auth()->user();
        $user = User::with('roles')->findOrFail($id);
        $becomes = ! $user->is_active;

        if (! $becomes && ($message = $this->refusal($user, $actor, $user->isAdmin(), false, $roles))) {
            $this->notify($message);

            return;
        }
        if ($user->isAdmin() && ! $actor->isAdmin()) {
            $this->notify(__('directory.users.admin_only'));

            return;
        }

        $user->forceFill(['is_active' => $becomes, 'deactivated_by_sync_at' => $becomes ? null : $user->deactivated_by_sync_at])->save();
        Audit::log($becomes ? 'user.reactivated' : 'user.deactivated', $user, ['source' => 'admin']);
        $message = __($becomes ? 'directory.users.reactivated' : 'directory.users.deactivated', ['name' => $user->name]);
        if (! $becomes) {
            $items = app(Offboarding::class)->for($user);
            if (Offboarding::needsAction($items)) {
                $message .= ' '.__('privacy.offboarding.heads_up', ['what' => Offboarding::sentence($items)]);
            }
        }
        $this->notify($message);
    }

    // ── Rules that protect administrators ────────────────────────────────────────────

    /** A reason the change must not happen, or null. */
    private function refusal(User $user, User $actor, bool $willBeAdmin, bool $willBeActive, Roles $roles): ?string
    {
        $wasAdmin = $user->exists && $user->isAdmin();

        // Changing an administrator (their password or email would be a way in) or granting the role: administrators only.
        if (! $actor->isAdmin() && ($wasAdmin || $willBeAdmin)) {
            return __('directory.users.admin_only');
        }
        if ($user->exists && $user->is($actor) && ($wasAdmin && ! $willBeAdmin || ! $willBeActive)) {
            return __('admin.users.not_yourself');
        }
        if ($wasAdmin && (! $willBeAdmin || ! $willBeActive) && $roles->wouldLeaveNoAdmin($user)) {
            return __('directory.users.last_admin');
        }

        return null;
    }

    /**
     * The role rows as [role id, department id|null], or null when they are not acceptable (an error is set).
     *
     * @return array<int, array{role: int, department: int|null}>|null
     */
    private function assignments(): ?array
    {
        $adminId = Role::where('key', Role::ADMIN)->value('id');
        $seen = [];
        $out = [];
        foreach ($this->roleRows as $row) {
            $role = (int) $row['role'];
            $department = ($row['department'] ?? '') === '' ? null : (int) $row['department'];
            if ($role === $adminId && $department !== null) {
                $this->addError('roleRows', __('directory.users.admin_company_wide'));

                return null;
            }
            $key = $role.'@'.($department ?? '');
            if (isset($seen[$key])) {
                $this->addError('roleRows', __('directory.users.role_twice'));

                return null;
            }
            $seen[$key] = true;
            $out[] = ['role' => $role, 'department' => $department];
        }

        return $out;
    }

    // ── Audit ────────────────────────────────────────────────────────────────────────

    /** @return array{fields: array, roles: string[], departments: string[]} */
    private function snapshot(User $user): array
    {
        return [
            'fields' => ['name' => $user->name, 'email' => $user->email, 'job_title' => $user->job_title, 'is_active' => $user->is_active],
            'roles' => $user->roles->map(fn (Role $r) => $r->key.($r->pivot->department_id ? '@'.Department::find($r->pivot->department_id)?->key : ''))->sort()->values()->all(),
            'departments' => $user->departments->map(fn (Department $d) => $d->key.($d->pivot->is_lead ? '*' : ''))->sort()->values()->all(),
        ];
    }

    private function audit(User $user, ?array $before, bool $wasActive, bool $passwordSet): void
    {
        $after = $this->snapshot($user);

        if ($before === null) {
            Audit::log('user.created', $user, ['source' => 'admin', 'roles' => $after['roles'], 'departments' => $after['departments']]);

            return;
        }

        $changed = array_keys(array_filter($after['fields'], fn ($v, $k) => $v !== $before['fields'][$k] && $k !== 'is_active', ARRAY_FILTER_USE_BOTH));
        if ($changed) {
            Audit::log('user.updated', $user, ['before' => array_intersect_key($before['fields'], array_flip($changed)), 'after' => array_intersect_key($after['fields'], array_flip($changed))]);
        }
        if ($wasActive !== $user->is_active) {
            Audit::log($user->is_active ? 'user.reactivated' : 'user.deactivated', $user, ['source' => 'admin']);
        }
        if ($before['roles'] !== $after['roles']) {
            Audit::log('user.roles_changed', $user, ['before' => $before['roles'], 'after' => $after['roles']]);
        }
        if ($before['departments'] !== $after['departments']) {
            Audit::log('user.departments_changed', $user, ['before' => $before['departments'], 'after' => $after['departments']]);
        }
        if ($passwordSet) {
            Audit::log('user.password_set', $user);
        }
    }

    // ── Page ─────────────────────────────────────────────────────────────────────────

    private function resetEditor(): void
    {
        $this->reset(['editId', 'readOnly', 'name', 'email', 'jobTitle', 'password', 'departmentRows', 'roleRows']);
        $this->isActive = true;
        $this->resetErrorBag();
    }

    private function attributeNames(): array
    {
        return [
            'name' => __('admin.users.name'),
            'email' => 'Email',
            'jobTitle' => __('admin.users.job_title'),
            'password' => __('ui.auth.password'),
            'departmentRows.*.department' => __('directory.users.department'),
            'roleRows.*.role' => __('admin.users.role'),
            'roleRows.*.department' => __('directory.users.scope'),
        ];
    }

    private function query(): Builder
    {
        $needle = Text::plain(trim($this->search));
        // Matched in PHP so Greek capitals, accents and final sigma behave on every database.
        $matching = $needle === '' ? null : User::query()->get(['id', 'name', 'email', 'job_title'])
            ->filter(fn (User $u) => str_contains(Text::plain($u->name.' '.$u->email.' '.$u->job_title), $needle))
            ->pluck('id');

        return User::query()
            ->with(['roles', 'departments'])
            ->when($matching !== null, fn (Builder $q) => $q->whereIn('id', $matching))
            ->when($this->roleFilter !== '', fn (Builder $q) => $q->whereHas('roles', fn (Builder $r) => $r->where('roles.id', (int) $this->roleFilter)))
            ->when($this->departmentFilter === 'none', fn (Builder $q) => $q->whereDoesntHave('departments'))
            ->when(ctype_digit($this->departmentFilter), fn (Builder $q) => $q->whereHas('departments', fn (Builder $d) => $d->where('departments.id', (int) $this->departmentFilter)))
            ->when($this->status === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->orderBy('name');
    }

    public function render()
    {
        $actor = auth()->user();
        abort_unless($actor?->can('users.view'), 403);

        return view('livewire.admin.users', [
            'users' => $this->query()->paginate(self::PER_PAGE),
            'roleOptions' => Role::orderBy('sort_order')->get(),
            'departmentOptions' => Department::orderBy('sort_order')->get(),
            'canManage' => $actor->can('users.manage'),
            'actorIsAdmin' => $actor->isAdmin(),
            'adminRoleId' => Role::where('key', Role::ADMIN)->value('id'),
            'localAuth' => (bool) config('portal.local_auth'),
        ])->title(__('admin.nav.users'));
    }
}
