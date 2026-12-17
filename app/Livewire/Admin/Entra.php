<?php

namespace App\Livewire\Admin;

use App\Models\Department;
use App\Models\EntraCandidate;
use App\Models\EntraMapping;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use App\Services\EntraMapper;
use App\Services\EntraSync;
use App\Support\GraphToken;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

/**
 * Microsoft 365 (Entra ID): the waiting list of new accounts, the nightly sync and the rules that
 * turn a person's Microsoft 365 department or group into suggested roles and departments.
 *
 * Seeing the page and running the sync needs `directory.sync`. Adding people and changing rules also
 * needs `users.manage` (it grants access), and only an administrator may hand out the administrator role.
 */
class Entra extends Component
{
    #[Url(as: 'tab')]
    public string $tab = 'pending';

    /** @var array<int, int|string> candidate ids ticked in the list */
    public array $selected = [];

    /** @var array<int, int|string> roles given to everyone approved in one go */
    public array $roleIds = [];

    /** @var array<int, int|string> departments added for everyone approved in one go */
    public array $extraDepartments = [];

    /** @var array<int|string, int|string|null> candidate id => department id chosen on the row */
    public array $rowDepartment = [];

    public bool $syncEnabled = false;

    public bool $groupsEnabled = false;

    public string $exclusions = '';

    public string $newSource = 'department';

    public string $newMatch = '';

    public ?int $newRoleId = null;

    public ?int $newDepartmentId = null;

    /** The report of the last run started from this page (kept only to be displayed). */
    #[Locked]
    public ?array $report = null;

    #[Locked]
    public ?string $syncError = null;

    public function mount(Settings $settings): void
    {
        $this->authorizeSync();

        $this->tab = $this->tab === 'ignored' ? 'ignored' : 'pending';
        $employee = Role::where('key', 'employee')->value('id');
        $this->roleIds = $employee ? [$employee] : [];
        $this->syncEnabled = (bool) $settings->get('entra_sync.enabled', false);
        $this->groupsEnabled = (bool) $settings->get('entra_sync.groups_enabled', false);
        $this->exclusions = (string) $settings->get('entra_sync.exclusions', '');
    }

    public function updatedTab(): void
    {
        $this->tab = $this->tab === 'ignored' ? 'ignored' : 'pending';
        $this->selected = [];
    }

    // ── The waiting list ─────────────────────────────────────────────────────────

    /**
     * Add the ticked people. Everyone gets the chosen roles (plus the roles of matching rules) and the
     * department picked on their row (pre-filled from the rules / their Microsoft 365 department) plus any
     * department picked for everyone.
     */
    public function approve(EntraMapper $mapper): void
    {
        $this->authorizeManage();
        $this->validate([
            'selected' => 'required|array|min:1',
            'selected.*' => 'integer',
            'roleIds' => 'required|array|min:1',
            'roleIds.*' => 'integer|exists:roles,id',
            'extraDepartments' => 'array',
            'extraDepartments.*' => 'integer|exists:departments,id',
            'rowDepartment' => 'array',
            'rowDepartment.*' => 'nullable|integer|exists:departments,id',
        ], [
            'selected.required' => __('admin.entra.pick_someone'),
            'selected.min' => __('admin.entra.pick_someone'),
            'roleIds.required' => __('admin.entra.pick_role'),
            'roleIds.min' => __('admin.entra.pick_role'),
        ]);

        $roles = Role::whereIn('id', array_map('intval', $this->roleIds))->get();
        $this->assertMayGrant($roles);

        $departments = Department::orderBy('sort_order')->get();
        $mappings = EntraMapping::query()->get();
        $mayGrantAdmin = (bool) auth()->user()?->isAdmin();

        $added = [];
        $skipped = [];
        DB::transaction(function () use ($roles, $departments, $mappings, $mapper, $mayGrantAdmin, &$added, &$skipped) {
            $candidates = EntraCandidate::whereIn('id', array_map('intval', $this->selected))->where('status', 'pending')->get();
            foreach ($candidates as $c) {
                $address = Str::lower((string) $c->address());
                if (User::where('microsoft_id', $c->microsoft_id)->when($address !== '', fn ($q) => $q->orWhere('email', $address))->exists()) {
                    $skipped[] = $c->name;
                    $c->delete();

                    continue;
                }

                $suggestion = $mapper->suggest($c, $departments, $mappings);
                $grant = $roles->keyBy('id');
                foreach (Role::whereIn('id', $suggestion['roles'])->get() as $mapped) {
                    // A rule can never hand the administrator role to someone unless an administrator is approving.
                    if (! $mapped->isAdmin() || $mayGrantAdmin) {
                        $grant->put($mapped->id, $mapped);
                    }
                }

                $user = User::create([
                    'name' => $c->name, 'email' => $address ?: null, 'microsoft_id' => $c->microsoft_id,
                    'job_title' => $c->job_title, 'is_active' => true,
                ]);
                foreach ($grant as $role) {
                    $user->assignRole($role);
                }
                $departmentIds = array_values(array_unique(array_map('intval', array_filter(array_merge(
                    [$this->rowDepartment[$c->id] ?? null],
                    $this->extraDepartments,
                )))));
                $user->departments()->sync($departmentIds);

                Audit::log('user.created', $user, [
                    'source' => 'microsoft_365', 'roles' => $grant->pluck('key')->values()->all(), 'departments' => $departmentIds,
                ]);
                Audit::log('entra.candidate_approved', $user, ['microsoft_id' => $c->microsoft_id, 'job_title' => $c->job_title]);
                $c->delete();
                $added[] = $user->name;
            }
        });

        $this->selected = [];
        $message = trans_choice('admin.entra.added', count($added), ['count' => count($added), 'names' => implode(', ', $added)]);
        if ($skipped) {
            $message .= ' '.__('admin.entra.already_there', ['names' => implode(', ', $skipped)]);
        }
        $this->dispatch('toast', text: $message);
    }

    public function ignoreSelected(): void
    {
        $this->authorizeSync();
        $this->validate(['selected' => 'required|array|min:1', 'selected.*' => 'integer'], [
            'selected.required' => __('admin.entra.pick_someone'),
            'selected.min' => __('admin.entra.pick_someone'),
        ]);

        foreach (EntraCandidate::whereIn('id', array_map('intval', $this->selected))->where('status', 'pending')->get() as $c) {
            $c->update(['status' => 'ignored', 'decided_by_user_id' => auth()->id(), 'decided_at' => now()]);
            Audit::log('entra.candidate_ignored', null, ['name' => $c->name, 'email' => $c->address(), 'microsoft_id' => $c->microsoft_id]);
        }
        $this->selected = [];
        $this->dispatch('toast', text: __('admin.entra.ignored_done'));
    }

    public function restore(int $id): void
    {
        $this->authorizeSync();
        $candidate = EntraCandidate::where('status', 'ignored')->findOrFail($id);
        $candidate->update(['status' => 'pending', 'decided_by_user_id' => null, 'decided_at' => null]);
        Audit::log('entra.candidate_restored', null, ['name' => $candidate->name, 'email' => $candidate->address()]);

        $this->dispatch('toast', text: __('admin.entra.restored', ['name' => $candidate->name]));
    }

    // ── The sync ─────────────────────────────────────────────────────────────────

    public function saveSync(Settings $settings): void
    {
        $this->authorizeSync();
        $this->validate(['exclusions' => 'nullable|string|max:5000']);

        $before = (array) $settings->get('entra_sync', []);
        $after = array_merge($before, [
            'enabled' => $this->syncEnabled,
            'groups_enabled' => $this->groupsEnabled,
            'exclusions' => trim(str_replace("\r\n", "\n", $this->exclusions)),
        ]);
        $settings->set('entra_sync', $after);
        Audit::log('entra.settings_changed', null, ['before' => $before ?: null, 'after' => $after]);

        $this->dispatch('toast', text: __('ui.saved'));
    }

    /** Run the sync now. With $dry nothing changes; $force applies deactivations even when the safety brake triggered. */
    public function runSync(EntraSync $sync, bool $dry = false, bool $force = false): void
    {
        $this->authorizeSync();
        $this->syncError = null;

        if (! $dry && ! $sync->enabled()) {
            $this->syncError = __('admin.entra.enable_first');

            return;
        }

        try {
            $this->report = $sync->run($dry, $force, auth()->user());
        } catch (RuntimeException $e) {
            $this->report = null;
            $this->syncError = $e->getMessage();

            return;
        }

        $this->dispatch('toast', text: $dry ? __('admin.entra.dry_done') : __('admin.entra.done'));
    }

    // ── Rules ────────────────────────────────────────────────────────────────────

    public function addMapping(): void
    {
        $this->authorizeManage();
        $data = $this->validate([
            'newSource' => 'required|in:department,group',
            'newMatch' => 'required|string|max:190',
            'newRoleId' => 'nullable|integer|exists:roles,id',
            'newDepartmentId' => 'nullable|integer|exists:departments,id',
        ], ['newMatch.required' => __('admin.entra.mapping_match_required')]);

        if (! $data['newRoleId'] && ! $data['newDepartmentId']) {
            $this->addError('newRoleId', __('admin.entra.mapping_target_required'));

            return;
        }
        if ($data['newRoleId']) {
            $this->assertMayGrant(Role::whereKey($data['newRoleId'])->get());
        }

        $mapping = EntraMapping::create([
            'source' => $data['newSource'], 'match' => trim($data['newMatch']),
            'role_id' => $data['newRoleId'] ?: null, 'department_id' => $data['newDepartmentId'] ?: null,
        ]);
        Audit::log('entra.mapping_added', null, [
            'source' => $mapping->source, 'match' => $mapping->match, 'role_id' => $mapping->role_id, 'department_id' => $mapping->department_id,
        ]);

        $this->reset('newMatch', 'newRoleId', 'newDepartmentId');
    }

    public function removeMapping(int $id): void
    {
        $this->authorizeManage();
        $mapping = EntraMapping::findOrFail($id);
        $mapping->delete();
        Audit::log('entra.mapping_removed', null, ['source' => $mapping->source, 'match' => $mapping->match]);
    }

    // ── Render ───────────────────────────────────────────────────────────────────

    public function render(EntraSync $sync, EntraMapper $mapper)
    {
        $this->authorizeSync();

        $departments = Department::orderBy('sort_order')->get();
        $mappings = EntraMapping::with(['role', 'department'])->orderBy('id')->get();
        $candidates = EntraCandidate::where('status', $this->tab)->orderBy('name')->get();

        $suggestions = [];
        if ($this->tab === 'pending') {
            foreach ($candidates as $c) {
                $suggestions[$c->id] = $mapper->suggest($c, $departments, $mappings);
                // The row's department select starts at the suggestion; what the administrator picks wins.
                if (! array_key_exists($c->id, $this->rowDepartment)) {
                    $this->rowDepartment[$c->id] = $suggestions[$c->id]['departments'][0] ?? null;
                }
            }
        }

        $roles = Role::orderBy('sort_order')->orderBy('id')->get();
        $user = auth()->user();

        return view('livewire.admin.entra', [
            'candidates' => $candidates,
            'suggestions' => $suggestions,
            'counts' => EntraCandidate::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'departments' => $departments,
            'roles' => $roles,
            'grantableRoles' => $roles->reject(fn (Role $r) => $r->isAdmin() && ! $user->isAdmin())->values(),
            'rolesById' => $roles->keyBy('id'),
            'mappings' => $mappings,
            'lastRun' => $sync->lastRun(),
            'missing' => GraphToken::missing(),
            'canManage' => $user->can('users.manage'),
            'syncOn' => $sync->enabled(),
        ])->title(__('admin.nav.entra'));
    }

    // ── Authorization ────────────────────────────────────────────────────────────

    private function authorizeSync(): void
    {
        abort_unless(auth()->user()?->can('directory.sync'), 403);
    }

    /** Approving people and changing rules hands out access, so it also needs `users.manage`. */
    private function authorizeManage(): void
    {
        $this->authorizeSync();
        abort_unless(auth()->user()->can('users.manage'), 403);
    }

    /** Only an administrator may give the administrator role. */
    private function assertMayGrant($roles): void
    {
        abort_if($roles->contains(fn (Role $r) => $r->isAdmin()) && ! auth()->user()->isAdmin(), 403);
    }
}
