<?php

namespace Tests\Feature;

use App\Auth\Permissions;
use App\Livewire\Admin\Roles;
use App\Models\AuditLog;
use App\Models\EntraMapping;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DirectoryRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en'); // the suite runs with the .env locale (Greek); these tests read English labels
    }

    private function page()
    {
        return Livewire::actingAs($this->makeUser(['admin']))->test(Roles::class);
    }

    private function id(string $key): int
    {
        return Role::where('key', $key)->value('id');
    }

    public function test_the_page_and_every_action_need_roles_manage(): void
    {
        Livewire::actingAs($this->makeUser(['employee']))->test(Roles::class)->assertForbidden();
        Livewire::actingAs($this->makeUser(['auditor']))->test(Roles::class)->assertForbidden();

        $outsider = $this->makeUser(['auditor']);
        foreach ([['create'], ['edit', $this->id('employee')], ['save'], ['delete'], ['toggleGroup', 'hub']] as $call) {
            $page = $this->page();
            $this->actingAs($outsider);
            $page->call(...$call)->assertForbidden();
        }
    }

    public function test_the_list_shows_every_role_with_people_counts(): void
    {
        $this->makeUser(['auditor']);

        $this->page()->assertSee('Administrator')->assertSee('Auditor')->assertSee('Employee')->assertSee('Manager');
    }

    public function test_a_custom_role_is_created_with_the_ticked_permissions(): void
    {
        $this->page()->call('create')
            ->set('names.en', 'People Viewer')->set('names.el', 'Προβολή ανθρώπων')->set('color', '#0891b2')
            ->set('selected', ['users.view', 'audit.view'])
            ->call('save')->assertHasNoErrors()->assertSet('editing', false);

        $role = Role::where('key', 'people-viewer')->first();
        $this->assertNotNull($role);
        $this->assertFalse($role->is_system);
        $this->assertEqualsCanonicalizing(['users.view', 'audit.view'], $role->permissions());
        $this->assertSame('#0891B2', $role->color);

        $holder = $this->makeUser(['people-viewer']);
        $this->assertTrue($holder->can('users.view'));
        $this->assertFalse($holder->can('users.manage'));
        $this->assertTrue(AuditLog::where('action', 'role.created')->exists());
    }

    public function test_a_custom_role_can_never_hold_the_wildcard_or_unknown_permissions(): void
    {
        $page = $this->page()->call('create')->set('names.en', 'Sneaky');

        $page->set('selected', ['*'])->call('save')->assertHasErrors('selected.0');
        $page->set('selected', ['made.up'])->call('save')->assertHasErrors('selected.0');
        $this->assertNull(Role::where('key', 'sneaky')->first());
    }

    public function test_the_administrator_role_is_read_only_for_permissions(): void
    {
        $admin = Role::where('key', 'admin')->first();

        $this->page()->call('edit', $admin->id)
            ->assertSet('isAdminRole', true)->assertSet('selected', Permissions::all())
            ->set('selected', [])->set('names.en', 'Boss')->call('save')->assertHasNoErrors();

        $this->assertSame([Permissions::ALL], $admin->fresh()->permissions(), 'its permissions cannot be changed');
        $this->assertSame('Boss', $admin->fresh()->name['en'], 'its name can');
    }

    public function test_the_matrix_changes_the_permissions_of_a_built_in_role_and_records_added_and_removed(): void
    {
        $auditor = Role::where('key', 'auditor')->first();
        $had = $auditor->permissions(); // includes whatever other modules grant by default
        $this->assertContains('users.view', $had);

        $this->page()->call('edit', $auditor->id)
            ->set('selected', ['audit.view', 'directory.sync'])->call('save')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(['audit.view', 'directory.sync'], $auditor->fresh()->permissions());
        $log = AuditLog::where('action', 'role.permissions_changed')->first();
        $this->assertSame(['directory.sync'], $log->metadata['added']);
        $this->assertEqualsCanonicalizing(array_values(array_diff($had, ['audit.view'])), $log->metadata['removed']);
        $this->assertTrue($this->makeUser(['auditor'])->can('directory.sync'));
        $this->assertFalse($this->makeUser(['auditor'])->can('users.view'));
    }

    public function test_a_whole_group_can_be_ticked_at_once(): void
    {
        $page = $this->page()->call('create')->call('toggleGroup', 'hub');
        $this->assertEqualsCanonicalizing(Permissions::groups()['hub'], $page->get('selected'));

        $page->call('toggleGroup', 'hub');
        $this->assertSame([], $page->get('selected'));
    }

    public function test_key_and_name_rules(): void
    {
        $page = $this->page()->call('create');

        $page->call('save')->assertHasErrors('names');
        $page->set('names.en', 'Admin')->set('key', 'admin')->call('save')->assertHasErrors('key');
        $page->set('names.en', 'X')->set('key', 'Bad Key')->call('save')->assertHasErrors('key');
        $page->set('names.en', 'X')->set('key', 'auditor')->call('save')->assertHasErrors('key');
        $page->set('names.en', 'Employee')->set('key', '')->call('save')->assertHasNoErrors();

        $this->assertNotNull(Role::where('key', 'employee-2')->first(), 'a generated key never collides with a built-in role');
    }

    public function test_editing_a_role_never_changes_its_key(): void
    {
        $role = Role::create(['key' => 'helper', 'name' => ['en' => 'Helper']]);

        $this->page()->call('edit', $role->id)->set('key', 'changed')->set('names.en', 'Helpers')->call('save');

        $this->assertSame('helper', $role->fresh()->key);
        $this->assertSame('Helpers', $role->fresh()->name['en']);
    }

    public function test_an_unused_custom_role_can_be_deleted(): void
    {
        $role = Role::create(['key' => 'helper', 'name' => ['en' => 'Helper']]);

        $this->page()->call('edit', $role->id)->call('delete')->assertHasNoErrors();

        $this->assertNull(Role::find($role->id));
        $this->assertTrue(AuditLog::where('action', 'role.deleted')->exists());
    }

    public function test_a_role_somebody_holds_or_a_mapping_uses_cannot_be_deleted(): void
    {
        $held = Role::create(['key' => 'held', 'name' => ['en' => 'Held']]);
        $this->makeUser(['held']);
        $mapped = Role::create(['key' => 'mapped', 'name' => ['en' => 'Mapped']]);
        EntraMapping::create(['source' => 'department', 'match' => 'Sales', 'role_id' => $mapped->id]);

        $this->page()->call('edit', $held->id)->call('delete')->assertHasErrors('delete');
        $this->page()->call('edit', $mapped->id)->call('delete')->assertHasErrors('delete');
        $this->assertNotNull(Role::find($held->id));
        $this->assertNotNull(Role::find($mapped->id));
    }

    public function test_built_in_roles_cannot_be_deleted_even_by_calling_the_action_directly(): void
    {
        foreach (['admin', 'employee', 'manager', 'auditor'] as $key) {
            $this->page()->call('edit', $this->id($key))->call('delete')->assertHasErrors('delete');
            $this->assertNotNull(Role::where('key', $key)->first(), $key);
        }
    }

    public function test_the_people_who_hold_a_role_are_listed_with_their_scope(): void
    {
        $this->makeUser([['manager', 'quality']], ['name' => 'Scoped Manager']);
        $this->makeUser(['manager'], ['name' => 'Company Manager']);

        $this->page()->call('edit', $this->id('manager'))->assertSee('Scoped Manager')->assertSee('Company Manager')->assertSee('Quality');
    }
}
