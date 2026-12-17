<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Livewire\Admin\Concerns\HasTranslatableNames;
use App\Livewire\Admin\Concerns\ValidatesAdminForms;
use App\Models\Department;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Departments: the teams that group people, limit roles ("manager of Logistics") and own rooms.
 * A department can only be deleted when nothing depends on it.
 */
class Departments extends Component
{
    use AuthorizesAdmin, HasTranslatableNames, ValidatesAdminForms;

    public bool $editing = false;

    /** null while creating. */
    #[Locked]
    public ?int $editId = null;

    public string $key = '';

    /** @var array<string, string> language => name */
    public array $names = [];

    public string $color = '#64748B';

    public string $notifyEmail = '';

    /** User id picked in "add a person". */
    public string $memberToAdd = '';

    // ── Editor ───────────────────────────────────────────────────────────────────────

    public function create(): void
    {
        $this->allow('departments.manage');
        $this->resetEditor();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->allow('departments.manage');
        $department = Department::findOrFail($id);

        $this->resetEditor();
        $this->editId = $department->id;
        $this->key = $department->key;
        $this->names = $this->textsFrom($department->name);
        $this->color = $department->color;
        $this->notifyEmail = (string) $department->notify_email;
        $this->editing = true;
    }

    public function close(): void
    {
        $this->editing = false;
        $this->resetEditor();
    }

    public function save(): void
    {
        $this->allow('departments.manage');
        $department = $this->editId ? Department::findOrFail($this->editId) : new Department;

        $names = $this->packTexts($this->names);
        if ($names === []) {
            $this->addError('names', __('directory.validation.name_needed'));

            return;
        }
        if (! $department->exists) {
            $this->key = $this->key !== '' ? $this->key : $this->uniqueKey($this->keyFrom($names), fn ($k) => Department::where('key', $k)->exists());
        }
        $this->notifyEmail = trim($this->notifyEmail);
        $this->validate([
            'key' => $department->exists ? 'nullable' : ['required', 'regex:/^[a-z0-9_-]+$/', 'max:60', 'unique:departments,key'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'notifyEmail' => 'nullable|email|max:255',
        ], $this->formMessages(), ['key' => __('admin.departments.key'), 'color' => __('admin.departments.color'), 'notifyEmail' => __('admin.departments.notify_email')]);

        $before = $department->exists ? ['name' => $department->name, 'color' => $department->color, 'notify_email' => $department->notify_email] : null;
        $values = ['name' => $names, 'color' => strtoupper($this->color), 'notify_email' => $this->notifyEmail !== '' ? strtolower($this->notifyEmail) : null];

        if ($department->exists) {
            $department->update($values);
        } else {
            $department = Department::create($values + ['key' => $this->key, 'sort_order' => (int) Department::max('sort_order') + 1]);
        }

        Audit::log($before ? 'department.updated' : 'department.created', $department, $before
            ? ['key' => $department->key, 'before' => $before, 'after' => $values]
            : ['key' => $department->key, 'name' => $names]);

        $this->notify(__('directory.departments.saved', ['name' => $department->label()]));
        $this->close();
    }

    public function delete(): void
    {
        $this->allow('departments.manage');
        $department = Department::findOrFail($this->editId);

        if ($reasons = $this->blockers($department)) {
            $this->addError('delete', implode(' ', $reasons));

            return;
        }
        $name = $department->label();
        Audit::log('department.deleted', $department, ['key' => $department->key, 'name' => $department->name]);
        $department->delete();

        $this->notify(__('directory.departments.deleted', ['name' => $name]));
        $this->close();
    }

    // ── Order ────────────────────────────────────────────────────────────────────────

    /** Drag and drop (wire:sort): the item and its new zero-based position. */
    public function reorder(int $id, int $position): void
    {
        $this->allow('departments.manage');
        $ids = Department::orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        abort_unless(in_array($id, $ids, true), 404);

        $ids = array_values(array_diff($ids, [$id]));
        array_splice($ids, max(0, min($position, count($ids))), 0, [$id]);
        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $departmentId) {
                Department::whereKey($departmentId)->update(['sort_order' => $i + 1]);
            }
        });
        Audit::log('department.reordered', null, ['order' => Department::orderBy('sort_order')->pluck('key')->all()]);
    }

    /** Keyboard and touch alternative to dragging. */
    public function move(int $id, string $direction): void
    {
        $this->allow('departments.manage');
        $ids = Department::orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        $index = array_search($id, $ids, true);
        abort_if($index === false, 404);

        $this->reorder($id, $direction === 'up' ? max(0, $index - 1) : min(count($ids) - 1, $index + 1));
    }

    // ── Members ──────────────────────────────────────────────────────────────────────

    public function addMember(): void
    {
        $this->allow('departments.manage');
        $department = Department::findOrFail($this->editId);
        $user = User::where('is_active', true)->findOrFail((int) $this->memberToAdd);

        $department->users()->syncWithoutDetaching([$user->id => ['is_lead' => false]]);
        Audit::log('department.member_added', $department, ['user' => $user->email]);
        $this->memberToAdd = '';
    }

    public function removeMember(int $userId): void
    {
        $this->allow('departments.manage');
        $department = Department::findOrFail($this->editId);
        $user = User::findOrFail($userId);

        $department->users()->detach($user->id);
        Audit::log('department.member_removed', $department, ['user' => $user->email]);
    }

    public function toggleLead(int $userId): void
    {
        $this->allow('departments.manage');
        $department = Department::findOrFail($this->editId);
        $member = $department->users()->where('users.id', $userId)->firstOrFail();
        $lead = ! $member->pivot->is_lead;

        $department->users()->updateExistingPivot($userId, ['is_lead' => $lead]);
        Audit::log('department.lead_changed', $department, ['user' => $member->email, 'lead' => $lead]);
    }

    // ── What depends on a department ─────────────────────────────────────────────────

    /** @return string[] reasons the department cannot be deleted (empty: it can) */
    private function blockers(Department $department): array
    {
        $reasons = [];
        if (($n = $department->users()->count()) > 0) {
            $reasons[] = trans_choice('directory.departments.blocked_members', $n, ['count' => $n]);
        }
        if (($n = DB::table('role_user')->where('department_id', $department->id)->count()) > 0) {
            $reasons[] = trans_choice('directory.departments.blocked_roles', $n, ['count' => $n]);
        }
        if (($n = DB::table('entra_mappings')->where('department_id', $department->id)->count()) > 0) {
            $reasons[] = trans_choice('directory.departments.blocked_mappings', $n, ['count' => $n]);
        }
        if (Schema::hasTable('rooms') && Schema::hasColumn('rooms', 'department_id') && ($n = DB::table('rooms')->where('department_id', $department->id)->count()) > 0) {
            $reasons[] = trans_choice('directory.departments.blocked_rooms', $n, ['count' => $n]);
        }

        return $reasons;
    }

    private function resetEditor(): void
    {
        $this->reset(['editId', 'key', 'notifyEmail', 'memberToAdd']);
        $this->color = '#64748B';
        $this->names = $this->emptyTexts();
        $this->resetErrorBag();
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('departments.manage'), 403);

        $editing = $this->editId ? Department::with('users')->find($this->editId) : null;

        return view('livewire.admin.departments', [
            'departments' => Department::withCount('users')->orderBy('sort_order')->orderBy('id')->get(),
            'languages' => $this->languages(),
            'members' => $editing?->users ?? collect(),
            'candidates' => $editing
                ? User::where('is_active', true)->whereNotIn('id', $editing->users->pluck('id'))->orderBy('name')->get(['id', 'name', 'email'])
                : collect(),
            'blockers' => $editing ? $this->blockers($editing) : [],
        ])->title(__('admin.nav.departments'));
    }
}
