<?php

namespace Tests\Feature;

use App\Auth\DepartmentScoped;
use App\Auth\Permissions;
use App\Models\Role;
use App\Services\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_roles_exist_after_migrating(): void
    {
        $this->assertEqualsCanonicalizing(['admin', 'manager', 'auditor', 'employee'], Role::pluck('key')->all());
        $this->assertTrue(Role::where('key', 'admin')->first()->permissions() === [Permissions::ALL]);
    }

    public function test_administrator_holds_every_permission(): void
    {
        $admin = $this->makeUser(['admin']);

        foreach (Permissions::all() as $permission) {
            $this->assertTrue($admin->can($permission), $permission);
        }
        $this->assertTrue($admin->isAdmin());
    }

    public function test_employee_holds_no_hub_permission(): void
    {
        $employee = $this->makeUser(['employee']);

        $this->assertFalse($employee->can('users.view'));
        $this->assertFalse($employee->can('settings.manage'));
        $this->assertFalse($employee->isAdmin());
    }

    public function test_a_global_role_grants_its_default_permissions(): void
    {
        $auditor = $this->makeUser(['auditor']);

        $this->assertTrue($auditor->can('audit.view'));
        $this->assertTrue($auditor->can('users.view'));
        $this->assertFalse($auditor->can('users.manage'));
    }

    public function test_a_department_scoped_role_only_applies_to_that_department(): void
    {
        $manager = $this->makeUser([['manager', 'logistics']]);
        $logistics = $this->department('logistics');
        $quality = $this->department('quality');

        $this->assertFalse($manager->can('users.view'), 'not company-wide');
        $this->assertTrue($manager->can('users.view', $logistics));
        $this->assertFalse($manager->can('users.view', $quality));
        $this->assertTrue($manager->hasPermissionAnywhere('users.view'));
        $this->assertSame([$logistics->id], $manager->departmentIdsWith('users.view'));
    }

    public function test_a_record_owned_by_a_department_is_checked_against_that_department(): void
    {
        $manager = $this->makeUser([['manager', 'logistics']]);
        $owned = new class($this->department('logistics')->id) implements DepartmentScoped
        {
            public function __construct(private int $id) {}

            public function scopeDepartmentId(): ?int
            {
                return $this->id;
            }
        };

        $this->assertTrue($manager->can('users.view', $owned));
    }

    public function test_guests_and_inactive_people_hold_nothing(): void
    {
        $inactive = $this->makeUser(['admin'], ['is_active' => false]);

        $this->assertFalse(Gate::forUser(null)->allows('users.view'));
        $this->assertFalse($inactive->can('users.view'));
    }

    public function test_abilities_outside_the_catalogue_fall_through(): void
    {
        $this->assertFalse(Permissions::exists('made.up'));
        $this->assertNull(Gate::raw('made.up'));
    }

    public function test_custom_roles_cannot_hold_the_wildcard_or_unknown_permissions(): void
    {
        $role = Role::create(['key' => 'helper', 'name' => ['en' => 'Helper']]);
        $role->setPermissions(['*', 'users.view', 'nonsense']);

        $this->assertSame(['users.view'], $role->permissions());
    }

    public function test_assigning_twice_does_not_duplicate(): void
    {
        $user = $this->makeUser(['employee']);
        $user->assignRole('employee');
        $user->assignRole('employee');

        $this->assertSame(1, $user->roles()->count());
    }

    public function test_the_last_administrator_is_protected(): void
    {
        $roles = app(Roles::class);
        $only = $this->makeUser(['admin']);

        $this->assertSame(1, $roles->adminCount());
        $this->assertTrue($roles->wouldLeaveNoAdmin($only));

        $this->makeUser(['admin']);
        $this->assertFalse($roles->wouldLeaveNoAdmin($only));
    }

    public function test_new_permissions_get_default_grants_once_and_removals_stick(): void
    {
        $auditor = Role::where('key', 'auditor')->first();
        $auditor->grants()->where('permission', 'audit.view')->delete();

        // Nothing new appeared, so the administrator's removal is respected.
        $this->assertSame(0, app(Roles::class)->syncDefaults());
        $this->assertNotContains('audit.view', $auditor->fresh()->permissions());
    }

    public function test_managing_people_implies_seeing_them(): void
    {
        $role = Role::create(['key' => 'people_admin', 'name' => ['en' => 'People admin']]);
        $role->setPermissions(['users.manage']);
        $person = $this->makeUser();
        $person->assignRole($role);

        $this->assertTrue($person->can('users.manage'));
        $this->assertTrue($person->can('users.view'));
    }
}
