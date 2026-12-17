<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Livewire\Admin\Concerns\ValidatesAdminForms;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use App\Services\Roster;
use App\Support\SystemCheck;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Add or update many people from an Excel / CSV file: upload → check → apply. The file is read again
 * when applying (nothing the browser sends back is trusted), roles and departments are only ever added.
 */
class UserImport extends Component
{
    use AuthorizesAdmin, ValidatesAdminForms, WithFileUploads;

    public $file = null;

    /** What checking found, for display: rows, new, update (names) and errors (sentences). */
    public ?array $review = null;

    public function updatedFile(): void
    {
        $this->allow('users.manage');
        $this->review = null;
        $this->resetErrorBag();

        $this->validate(['file' => 'required|file|max:10240|extensions:csv,txt,xlsx,xls'], $this->formMessages(), ['file' => __('admin.import.file')]);
        $this->review = $this->check();
    }

    public function apply(): void
    {
        $this->allow('users.manage');
        $this->validate(['file' => 'required|file|max:10240|extensions:csv,txt,xlsx,xls'], $this->formMessages(), ['file' => __('admin.import.file')]);

        $review = $this->check();
        if ($review['errors'] !== []) {
            $this->review = $review;

            return;
        }

        $roster = app(Roster::class);
        $rows = $this->rows();
        [$created, $updated] = DB::transaction(fn () => $roster->apply($rows));
        Audit::log('roster.imported', null, [
            'created' => $created, 'updated' => $updated, 'rows' => count($rows),
            'file' => mb_substr((string) $this->file->getClientOriginalName(), 0, 120),
            'emails' => array_slice(array_column($rows, 'email'), 0, 200),
        ]);

        session()->flash('status', __('admin.import.done', ['created' => $created, 'updated' => $updated]));
        $this->redirectRoute('admin.users', navigate: true);
    }

    /** @return array{rows: int, new: string[], update: string[], errors: string[]} */
    private function check(): array
    {
        try {
            $rows = $this->rows();
        } catch (Throwable $e) {
            return ['rows' => 0, 'new' => [], 'update' => [], 'errors' => [__('admin.import.unreadable', ['error' => $e->getMessage()])]];
        }

        $roster = app(Roster::class);
        $preview = $roster->preview($rows);

        return [
            'rows' => count($rows),
            'new' => $preview['create'],
            'update' => $preview['update'],
            'errors' => array_merge($roster->validate($rows, __('admin.import.file')), $this->refusals($rows)),
        ];
    }

    /** @return array<int, array> */
    private function rows(): array
    {
        $extension = strtolower((string) $this->file->getClientOriginalExtension());
        $extension = $extension === 'txt' ? 'csv' : $extension;
        if ($extension !== 'csv' && ($missing = array_merge(app(SystemCheck::class)->missingFor('zip'), app(SystemCheck::class)->missingFor('excel')))) {
            throw new \RuntimeException(__('admin.system.missing', ['ext' => implode(', ', $missing)]));
        }

        return app(Roster::class)->read($this->file->getRealPath(), $extension);
    }

    /**
     * Only an administrator may hand out the administrator role or change an administrator
     * (a password or email set here would be a way in).
     *
     * @return string[]
     */
    private function refusals(array $rows): array
    {
        if (auth()->user()->isAdmin()) {
            return [];
        }

        $adminEmails = User::query()
            ->whereIn('email', array_filter(array_column($rows, 'email')))
            ->whereIn('id', DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('roles.key', Role::ADMIN)->whereNull('role_user.department_id')->select('role_user.user_id'))
            ->pluck('email')->all();

        $errors = [];
        foreach ($rows as $row) {
            $at = __('admin.import.file').' '.$row['line'];
            if (collect($row['roles'])->contains(fn ($a) => $a['role'] === Role::ADMIN)) {
                $errors[] = "$at: ".__('directory.users.admin_only');
            } elseif (in_array($row['email'], $adminEmails, true)) {
                $errors[] = "$at: ".__('directory.import.touches_admin', ['email' => $row['email']]);
            }
        }

        return $errors;
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('users.manage'), 403);

        return view('livewire.admin.users-import')->title(__('admin.import.title'));
    }
}
