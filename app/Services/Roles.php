<?php

namespace App\Services;

use App\Auth\Permissions;
use App\Models\Role;
use App\Models\User;
use App\Modules\ModuleRegistry;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/** System roles, their default grants, and the "keep at least one administrator" rule. */
class Roles
{
    /** key => [name, description, colour, sort]. The grants come from the modules (defaultGrants). */
    public const SYSTEM = [
        'admin' => [['el' => 'Διαχειριστής', 'en' => 'Administrator'], ['el' => 'Πλήρης πρόσβαση, χρήστες, ρόλοι και ρυθμίσεις.', 'en' => 'Everything, including people, roles and settings.'], '#C0322B', 1],
        'manager' => [['el' => 'Προϊστάμενος', 'en' => 'Manager'], ['el' => 'Βλέπει τους ανθρώπους της εταιρείας και διαχειρίζεται ό,τι του ανατεθεί.', 'en' => 'Sees the company directory and manages what is assigned to them.'], '#2563EB', 2],
        'auditor' => [['el' => 'Ελεγκτής', 'en' => 'Auditor'], ['el' => 'Διαβάζει τα πάντα και το αρχείο ενεργειών. Δεν αλλάζει τίποτα.', 'en' => 'Reads everything and the audit trail. Changes nothing.'], '#7C3AED', 3],
        'employee' => [['el' => 'Εργαζόμενος', 'en' => 'Employee'], ['el' => 'Κάθε εργαζόμενος που έχει λογαριασμό.', 'en' => 'Every person who has an account.'], '#64748B', 4],
    ];

    /** The role every signed-in person is given when no other is chosen. */
    public const DEFAULT = 'employee';

    public function __construct(private Settings $settings, private ModuleRegistry $modules) {}

    /** Create the system roles that are missing. Existing roles are left exactly as they are. */
    public function ensureSystemRoles(): void
    {
        foreach (self::SYSTEM as $key => [$name, $description, $color, $sort]) {
            $role = Role::firstOrCreate(['key' => $key], [
                'name' => $name, 'description' => $description, 'color' => $color, 'is_system' => true, 'sort_order' => $sort,
            ]);
            if ($key === Role::ADMIN) {
                $role->setPermissions([Permissions::ALL]);
            }
        }
    }

    /**
     * Give the default grants of every module for permissions that appeared since the last run.
     * What an administrator removed from a role stays removed: each permission is offered once.
     */
    public function syncDefaults(): int
    {
        $this->ensureSystemRoles();
        $seen = (array) $this->settings->get('permissions_seen', []);
        $new = array_values(array_diff(Permissions::all(), $seen));
        if ($new === []) {
            return 0;
        }

        $granted = 0;
        foreach ($this->modules->defaultGrants() as $roleKey => $permissions) {
            $role = Role::where('key', $roleKey)->first();
            foreach (array_intersect($permissions, $new) as $permission) {
                if ($role) {
                    $role->grants()->firstOrCreate(['permission' => $permission]);
                    $granted++;
                }
            }
        }
        $this->settings->set('permissions_seen', array_values(array_unique(array_merge($seen, $new))));

        return $granted;
    }

    /** Active administrators, optionally not counting one person (who is about to lose the role or be deactivated). */
    public function adminCount(?int $except = null): int
    {
        return User::query()
            ->where('is_active', true)
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->whereIn('id', DB::table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('roles.key', Role::ADMIN)->whereNull('role_user.department_id')
                ->select('role_user.user_id'))
            ->count();
    }

    public function wouldLeaveNoAdmin(User $user): bool
    {
        return $user->isAdmin() && $this->adminCount($user->id) === 0;
    }
}
