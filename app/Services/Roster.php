<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads and applies a roster: from a pack's people.csv or from an Excel/CSV upload in
 * Admin → Users → Import. Columns: name, email, roles, departments, job_title, password.
 * People are matched by email; roles and departments are added, never removed.
 *
 * `roles` lists role keys separated by `;`. A role can be limited to one department with `@`:
 * `employee;manager@logistics` makes the person a manager for Logistics only. Without any role a
 * new person becomes an employee. (The old single `role` column is read as `roles`.)
 */
class Roster
{
    public const COLUMNS = ['name', 'email', 'roles', 'departments', 'job_title', 'password'];

    /** Read a .csv, .xlsx or .xls file into normalised rows. */
    public function read(string $path, ?string $extension = null): array
    {
        $extension = strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));
        $table = $extension === 'csv' ? $this->csvTable($path) : $this->sheetTable($path);

        $header = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\u{FEFF}")), array_shift($table) ?? []);
        $rows = [];
        foreach ($table as $i => $cells) {
            if (trim(implode('', array_map('strval', $cells))) === '') {
                continue;
            }
            $r = [];
            foreach ($header as $n => $col) {
                $r[$col] = trim((string) ($cells[$n] ?? ''));
            }
            $departments = [];
            foreach (array_filter(array_map('trim', preg_split('/[;,]/', $r['departments'] ?? ''))) as $d) {
                $departments[rtrim($d, '*')] = str_ends_with($d, '*');
            }
            $roles = [];
            foreach (array_filter(array_map('trim', preg_split('/[;,]/', strtolower($r['roles'] ?? $r['role'] ?? '')))) as $assignment) {
                [$roleKey, $departmentKey] = array_pad(explode('@', $assignment, 2), 2, null);
                $roles[] = ['role' => trim($roleKey), 'department' => $departmentKey ? trim($departmentKey) : null];
            }
            $rows[] = [
                'line' => $i + 2,
                'name' => $r['name'] ?? '',
                'email' => strtolower($r['email'] ?? '') ?: null,
                'roles' => $roles,
                'job_title' => ($r['job_title'] ?? '') ?: null,
                'password' => ($r['password'] ?? '') ?: null,
                'departments' => $departments,
            ];
        }

        return $rows;
    }

    /**
     * Problems per row, as readable sentences. $extraDepartments and $extraRoles: keys being created alongside.
     */
    public function validate(array $rows, string $source = 'people.csv', array $extraDepartments = [], array $extraRoles = []): array
    {
        $errors = [];
        $known = array_merge($extraDepartments, Department::existingKeys());
        $knownRoles = array_merge($extraRoles, Role::existingKeys());
        $seen = [];
        foreach ($rows as $p) {
            $at = "$source line {$p['line']}";
            if ($p['name'] === '') {
                $errors[] = "$at: 'name' is required.";
            }
            if (! $p['email']) {
                $errors[] = "$at: 'email' is required (people sign in with it).";
            } elseif (! filter_var($p['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = "$at: '{$p['email']}' is not a valid email.";
            } elseif (isset($seen[$p['email']])) {
                $errors[] = "$at: '{$p['email']}' appears twice.";
            }
            $seen[$p['email']] = true;
            foreach ($p['roles'] as $a) {
                if (! in_array($a['role'], $knownRoles, true)) {
                    $errors[] = "$at: unknown role '{$a['role']}'".($knownRoles ? ' ('.implode(', ', $knownRoles).')' : '').'.';
                }
                if ($a['department'] !== null && ! in_array($a['department'], $known, true)) {
                    $errors[] = "$at: role '{$a['role']}' is limited to unknown department '{$a['department']}'.";
                }
            }
            foreach (array_keys($p['departments']) as $key) {
                if (! in_array($key, $known, true)) {
                    $errors[] = "$at: unknown department '$key'.";
                }
            }
        }

        return $errors;
    }

    /** What applying would do: [create => [...names], update => [...names]]. */
    public function preview(array $rows): array
    {
        $existing = User::whereIn('email', array_filter(array_column($rows, 'email')))->pluck('email')->flip();

        return [
            'create' => array_values(array_map(fn ($r) => $r['name'], array_filter($rows, fn ($r) => ! isset($existing[$r['email']])))),
            'update' => array_values(array_map(fn ($r) => $r['name'], array_filter($rows, fn ($r) => isset($existing[$r['email']])))),
        ];
    }

    /** Create or update people. Returns [created, updated]. */
    public function apply(array $rows): array
    {
        [$created, $updated] = [0, 0];
        $departments = Department::query()->pluck('id', 'key');
        $roles = Role::query()->pluck('id', 'key');
        foreach ($rows as $p) {
            $user = User::where('email', $p['email'])->first() ?? new User(['email' => $p['email']]);
            $user->exists ? $updated++ : $created++;
            $user->fill(['name' => $p['name'], 'job_title' => $p['job_title'] ?: $user->job_title]);
            if ($p['password'] && ! $user->password) {
                $user->password = $p['password'];
            }
            $user->save();

            $sync = [];
            foreach ($p['departments'] as $key => $lead) {
                if (isset($departments[$key])) {
                    $sync[$departments[$key]] = ['is_lead' => $lead];
                }
            }
            $user->departments()->syncWithoutDetaching($sync);

            // Roles are added, never taken away; a person with no role at all becomes an employee.
            foreach ($p['roles'] as $a) {
                if (isset($roles[$a['role']])) {
                    $user->assignRole($roles[$a['role']], $a['department'] ? ($departments[$a['department']] ?? null) : null);
                }
            }
            if ($user->roles()->doesntExist() && isset($roles[Roles::DEFAULT])) {
                $user->assignRole($roles[Roles::DEFAULT]);
            }
        }

        return [$created, $updated];
    }

    private function csvTable(string $path): array
    {
        $handle = fopen($path, 'r');
        $first = (string) fgets($handle);
        rewind($handle);
        // Excel in Greek locales saves CSV with ';'.
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $table = [];
        while (($data = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $table[] = $data;
        }
        fclose($handle);

        return $table;
    }

    private function sheetTable(string $path): array
    {
        return IOFactory::load($path)->getActiveSheet()->toArray(null, true, true, false);
    }
}
