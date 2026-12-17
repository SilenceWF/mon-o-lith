<?php

namespace App\Http\Controllers\Admin;

use App\Exports\Table;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use App\Services\Roster;
use App\Support\SystemCheck;

/** Downloads for the people page: the import template and the people list as Excel. */
class UserFilesController extends Controller
{
    /** A ready-to-fill CSV with the expected columns (opens in Excel; the BOM keeps Greek letters intact). */
    public function template()
    {
        $csv = "\u{FEFF}".implode(',', array_slice(Roster::COLUMNS, 0, 5))."\n"
            .'Jane Doe,jane.doe@example.com,employee;manager@logistics,logistics*;quality,Logistics Manager'."\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="people-template.csv"',
        ]);
    }

    public function export(SystemCheck $system)
    {
        if ($missing = array_merge($system->missingFor('zip'), $system->missingFor('excel'))) {
            return back()->withErrors(['export' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }

        $departments = Department::pluck('key', 'id');
        $rows = User::with(['roles', 'departments'])->orderBy('name')->get()->map(fn (User $u) => [
            $u->name,
            $u->email,
            $u->job_title,
            $u->roles->map(fn (Role $r) => $r->key.($r->pivot->department_id ? '@'.($departments[$r->pivot->department_id] ?? '') : ''))->implode(';'),
            $u->departments->map(fn (Department $d) => $d->key.($d->pivot->is_lead ? '*' : ''))->implode(';'),
            $u->is_active ? __('directory.users.status_active') : __('directory.users.status_inactive'),
            $u->last_login_at ? local_dt($u->last_login_at) : '',
        ])->all();

        Audit::log('users.exported', null, ['rows' => count($rows)]);

        return (new Table(__('admin.users.title')))
            ->sheet(__('admin.users.title'), [
                __('admin.users.name'), 'Email', __('admin.users.job_title'), __('admin.users.role'),
                __('admin.departments.column'), __('directory.users.status'), __('admin.users.last_login'),
            ], $rows)
            ->download('people-'.now()->format('Y-m-d').'.xlsx');
    }
}
