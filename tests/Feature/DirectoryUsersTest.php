<?php

namespace Tests\Feature;

use App\Livewire\Admin\Users;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DirectoryUsersTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $key): int
    {
        return Role::where('key', $key)->value('id');
    }

    /** A person with the permission to manage people (but who is not an administrator). */
    private function peopleManager(): User
    {
        $role = Role::create(['key' => 'hr', 'name' => ['en' => 'HR']]);
        $role->setPermissions(['users.view', 'users.manage']);

        return $this->makeUser(['hr']);
    }

    private function fill($component, string $name, string $email, ?array $roles = null)
    {
        return $component->set('name', $name)->set('email', $email)
            ->set('roleRows', $roles ?? [['role' => (string) $this->role('employee'), 'department' => '']]);
    }

    public function test_the_page_needs_the_users_view_permission(): void
    {
        Livewire::actingAs($this->makeUser(['employee']))->test(Users::class)->assertForbidden();
        Livewire::actingAs($this->makeUser(['auditor']))->test(Users::class)->assertOk();
    }

    public function test_every_action_checks_users_manage_not_just_the_page(): void
    {
        $victim = $this->makeUser(['employee']);
        $viewer = $this->makeUser(['auditor']);
        // A fresh component per call: after an aborted request the test harness cannot reuse the old one.
        $viewerPage = fn () => Livewire::actingAs($viewer)->test(Users::class);

        $viewerPage()->call('create')->assertForbidden();
        $viewerPage()->call('addRole')->assertForbidden();
        $viewerPage()->call('toggleActive', $victim->id)->assertForbidden();
        $viewerPage()->call('edit', $victim->id)->assertOk()->assertSet('readOnly', true);
        $viewerPage()->call('edit', $victim->id)->call('save')->assertForbidden();
        $this->assertTrue($victim->fresh()->is_active);
    }

    public function test_a_person_is_created_with_roles_departments_and_an_audit_entry(): void
    {
        $quality = $this->department('quality');
        $admin = $this->makeUser(['admin']);

        $c = Livewire::actingAs($admin)->test(Users::class)->call('create');
        $this->fill($c, 'Ann Lee', '  ANN.Lee@Example.test ', [
            ['role' => (string) $this->role('employee'), 'department' => ''],
            ['role' => (string) $this->role('manager'), 'department' => (string) $quality->id],
        ])->set('jobTitle', 'Lead')->set('departmentRows', [['department' => (string) $quality->id, 'lead' => true]])
            ->call('save')->assertHasNoErrors()->assertSet('editing', false);

        $ann = User::where('email', 'ann.lee@example.test')->first();
        $this->assertNotNull($ann);
        $this->assertSame('Lead', $ann->job_title);
        $this->assertTrue($ann->hasRole('employee', 'manager'));
        $this->assertTrue($ann->can('users.view', $quality));
        $this->assertFalse($ann->can('users.view'), 'the manager role is limited to Quality');
        $this->assertTrue((bool) $ann->departments->first()->pivot->is_lead);

        $log = AuditLog::where('action', 'user.created')->latest('id')->first();
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertSame($ann->id, $log->target_user_id);
        $this->assertContains('manager@quality', $log->metadata['roles']);
    }

    public function test_email_is_required_unique_and_valid_and_at_least_one_role_is_needed(): void
    {
        $this->makeUser(['employee'], ['email' => 'taken@example.test']);
        $c = Livewire::actingAs($this->makeUser(['admin']))->test(Users::class)->call('create');

        $this->fill($c, 'X', 'taken@example.test')->call('save')->assertHasErrors('email');
        $this->fill($c, 'X', 'not-an-email')->call('save')->assertHasErrors('email');
        $this->fill($c, '', 'ok@example.test')->call('save')->assertHasErrors('name');
        $this->fill($c, 'X', 'ok@example.test', [])->call('save')->assertHasErrors('roleRows');
        $this->assertSame(0, User::where('email', 'ok@example.test')->count());
    }

    public function test_the_same_role_twice_and_a_scoped_administrator_are_refused(): void
    {
        $quality = $this->department('quality');
        $c = Livewire::actingAs($this->makeUser(['admin']))->test(Users::class)->call('create');
        $employee = (string) $this->role('employee');

        $this->fill($c, 'X', 'x@example.test', [['role' => $employee, 'department' => ''], ['role' => $employee, 'department' => '']])
            ->call('save')->assertHasErrors('roleRows');
        $this->fill($c, 'X', 'x@example.test', [['role' => (string) $this->role('admin'), 'department' => (string) $quality->id]])
            ->call('save')->assertHasErrors('roleRows');
        $this->assertSame(0, User::where('email', 'x@example.test')->count());
    }

    public function test_editing_records_what_changed(): void
    {
        $person = $this->makeUser(['employee'], ['name' => 'Old Name', 'email' => 'old@example.test']);
        $logistics = $this->department('logistics');

        Livewire::actingAs($this->makeUser(['admin']))->test(Users::class)->call('edit', $person->id)
            ->set('name', 'New Name')
            ->set('roleRows', [['role' => (string) $this->role('employee'), 'department' => ''], ['role' => (string) $this->role('auditor'), 'department' => '']])
            ->set('departmentRows', [['department' => (string) $logistics->id, 'lead' => false]])
            ->call('save')->assertHasNoErrors();

        $person->refresh();
        $this->assertSame('New Name', $person->name);
        $updated = AuditLog::where('action', 'user.updated')->first()->metadata;
        $this->assertSame(['name' => 'Old Name'], $updated['before']);
        $this->assertSame(['name' => 'New Name'], $updated['after']);
        $roles = AuditLog::where('action', 'user.roles_changed')->first()->metadata;
        $this->assertSame(['employee'], $roles['before']);
        $this->assertSame(['auditor', 'employee'], $roles['after']);
        $this->assertTrue(AuditLog::where('action', 'user.departments_changed')->exists());
    }

    public function test_nobody_can_remove_their_own_administrator_role_or_deactivate_themselves(): void
    {
        $other = $this->makeUser(['admin']);
        $me = $this->makeUser(['admin']);
        $c = Livewire::actingAs($me)->test(Users::class);

        $c->call('edit', $me->id)->set('roleRows', [['role' => (string) $this->role('employee'), 'department' => '']])->call('save')->assertHasErrors('roleRows');
        $c->call('edit', $me->id)->set('isActive', false)->call('save')->assertHasErrors('roleRows');
        $c->call('toggleActive', $me->id);

        $this->assertTrue($me->fresh()->isAdmin());
        $this->assertTrue($me->fresh()->is_active);
        $this->assertTrue($other->fresh()->is_active);
    }

    public function test_an_administrator_can_deactivate_and_reactivate_another_person(): void
    {
        $person = $this->makeUser(['employee'], ['deactivated_by_sync_at' => now(), 'is_active' => false]);
        $c = Livewire::actingAs($this->makeUser(['admin']))->test(Users::class);

        $c->call('toggleActive', $person->id);
        $this->assertTrue($person->fresh()->is_active);
        $this->assertNull($person->fresh()->deactivated_by_sync_at, 'an administrator\'s decision replaces the sync\'s');
        $this->assertTrue(AuditLog::where('action', 'user.reactivated')->exists());

        $c->call('toggleActive', $person->id);
        $this->assertFalse($person->fresh()->is_active);
        $this->assertTrue(AuditLog::where('action', 'user.deactivated')->exists());
    }

    public function test_an_administrator_can_remove_another_administrators_role_while_one_remains(): void
    {
        $actor = $this->makeUser(['admin']);
        $other = $this->makeUser(['admin']);

        Livewire::actingAs($actor)->test(Users::class)->call('edit', $other->id)
            ->set('roleRows', [['role' => (string) $this->role('employee'), 'department' => '']])->call('save')->assertHasNoErrors();

        $this->assertFalse($other->fresh()->isAdmin());
        $this->assertSame(1, app(Roles::class)->adminCount());
    }

    public function test_people_managers_who_are_not_administrators_cannot_touch_administrators_or_grant_the_role(): void
    {
        $manager = $this->peopleManager();
        $admin = $this->makeUser(['admin'], ['email' => 'boss@example.test']);
        $person = $this->makeUser(['employee']);
        $c = Livewire::actingAs($manager)->test(Users::class);

        // Opening an administrator is read-only, saving or deactivating is refused on the server.
        $c->call('edit', $admin->id)->assertSet('readOnly', true)->set('email', 'hijacked@example.test')->call('save')->assertHasErrors('roleRows');
        $c->call('toggleActive', $admin->id);
        $this->assertSame('boss@example.test', $admin->fresh()->email);
        $this->assertTrue($admin->fresh()->is_active);

        // Granting the administrator role is refused.
        $c->call('edit', $person->id)->assertSet('readOnly', false)
            ->set('roleRows', [['role' => (string) $this->role('admin'), 'department' => '']])->call('save')->assertHasErrors('roleRows');
        $this->assertFalse($person->fresh()->isAdmin());

        // Ordinary people are fine.
        $c->call('edit', $person->id)->set('jobTitle', 'Clerk')->set('roleRows', [['role' => (string) $this->role('employee'), 'department' => '']])->call('save')->assertHasNoErrors();
        $this->assertSame('Clerk', $person->fresh()->job_title);
    }

    public function test_search_and_filters_narrow_the_list(): void
    {
        $quality = $this->department('quality');
        $anna = $this->makeUser(['employee'], ['name' => 'Anna Quality', 'email' => 'anna@example.test']);
        $anna->departments()->attach($quality->id);
        $this->makeUser(['auditor'], ['name' => 'Bob Auditor', 'email' => 'bob@example.test']);
        $this->makeUser(['employee'], ['name' => 'Gone Person', 'email' => 'gone@example.test', 'is_active' => false]);
        $c = Livewire::actingAs($this->makeUser(['admin']))->test(Users::class);

        $c->assertSee('Anna Quality')->assertSee('Bob Auditor')->assertDontSee('Gone Person');
        $c->set('search', 'bob')->assertSee('Bob Auditor')->assertDontSee('Anna Quality');
        $c->set('search', '')->set('roleFilter', (string) $this->role('auditor'))->assertSee('Bob Auditor')->assertDontSee('Anna Quality');
        $c->set('roleFilter', '')->set('departmentFilter', (string) $quality->id)->assertSee('Anna Quality')->assertDontSee('Bob Auditor');
        $c->set('departmentFilter', 'none')->assertSee('Bob Auditor')->assertDontSee('Anna Quality');
        $c->set('departmentFilter', '')->set('status', 'inactive')->assertSee('Gone Person')->assertDontSee('Bob Auditor');
        $c->set('status', 'all')->assertSee('Gone Person')->assertSee('Bob Auditor');
    }

    public function test_the_list_is_paginated(): void
    {
        foreach (range(1, 24) as $i) {
            $this->makeUser(['employee'], ['name' => sprintf('Person %02d Zed', $i)]);
        }
        $c = Livewire::actingAs($this->makeUser(['admin']))->test(Users::class);

        $c->assertSee('Person 01 Zed')->assertDontSee('Person 24 Zed')->call('nextPage')->assertSee('Person 24 Zed');
    }

    public function test_a_local_password_is_stored_only_when_local_sign_in_is_on(): void
    {
        $person = $this->makeUser(['employee']);
        $c = Livewire::actingAs($this->makeUser(['admin']))->test(Users::class);

        config(['portal.local_auth' => false]);
        $c->call('edit', $person->id)->set('password', 'secret-pass-1')->call('save');
        $this->assertNull($person->fresh()->password);

        config(['portal.local_auth' => true]);
        $c->call('edit', $person->id)->set('password', 'secret-pass-1')->call('save');
        $this->assertTrue(\Hash::check('secret-pass-1', $person->fresh()->password));
        $this->assertTrue(AuditLog::where('action', 'user.password_set')->exists());
        $c->call('edit', $person->id)->set('password', 'short')->call('save')->assertHasErrors('password');
        $this->assertInstanceOf(Department::class, $this->department('x'));
    }
}
