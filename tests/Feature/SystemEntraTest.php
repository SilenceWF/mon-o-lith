<?php

namespace Tests\Feature;

use App\Livewire\Admin\Entra;
use App\Models\AuditLog;
use App\Models\EntraCandidate;
use App\Models\EntraMapping;
use App\Models\Role;
use App\Models\User;
use App\Services\EntraMapper;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SystemEntraTest extends TestCase
{
    use RefreshDatabase;

    private function candidate(array $attributes = []): EntraCandidate
    {
        static $n = 0;
        $n++;

        return EntraCandidate::create($attributes + [
            'microsoft_id' => "ms-$n", 'name' => "Newcomer $n", 'email' => "newcomer$n@example.test",
            'upn' => "newcomer$n@example.test", 'status' => 'pending', 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
    }

    private function role(string $key): Role
    {
        return Role::where('key', $key)->firstOrFail();
    }

    /** Someone who may run the sync and add people, but is not an administrator. */
    private function directoryManager(): User
    {
        $role = Role::firstOrCreate(['key' => 'directory_team'], ['name' => ['en' => 'Directory team']]);
        $role->setPermissions(['directory.sync', 'users.manage']);
        $user = $this->makeUser(['employee']);
        $user->assignRole($role);

        return $user;
    }

    private function admin(): User
    {
        return $this->makeUser(['admin']);
    }

    // ── Who may open it ──────────────────────────────────────────────────────────

    public function test_only_people_with_the_directory_permission_open_the_page(): void
    {
        Livewire::actingAs($this->makeUser(['employee']))->test(Entra::class)->assertForbidden();
        Livewire::actingAs($this->makeUser(['auditor']))->test(Entra::class)->assertForbidden();
        Livewire::actingAs($this->admin())->test(Entra::class)->assertOk();
    }

    public function test_the_page_route_is_guarded_too(): void
    {
        $this->markInstalled();
        $this->get(route('admin.entra'))->assertRedirect(route('login'));
        $this->actingAs($this->makeUser(['employee']))->get(route('admin.entra'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.entra'))->assertOk()->assertSee(__('admin.entra.mappings'));
    }

    // ── Approving ────────────────────────────────────────────────────────────────

    public function test_employee_is_the_default_role(): void
    {
        Livewire::actingAs($this->admin())->test(Entra::class)->assertSet('roleIds', [$this->role('employee')->id]);
    }

    public function test_approving_creates_the_person_with_roles_and_departments(): void
    {
        $c = $this->candidate(['job_title' => 'Planner']);
        $logistics = $this->department('logistics');
        $quality = $this->department('quality');

        Livewire::actingAs($this->admin())->test(Entra::class)
            ->set('selected', [(string) $c->id])
            ->set('roleIds', [$this->role('employee')->id, $this->role('auditor')->id])
            ->set('extraDepartments', [$quality->id])
            ->set('rowDepartment.'.$c->id, $logistics->id)
            ->call('approve')
            ->assertHasNoErrors();

        $user = User::where('microsoft_id', $c->microsoft_id)->firstOrFail();
        $this->assertSame($c->email, $user->email);
        $this->assertSame('Planner', $user->job_title);
        $this->assertTrue($user->is_active);
        $this->assertEqualsCanonicalizing(['employee', 'auditor'], $user->roles->pluck('key')->all());
        $this->assertEqualsCanonicalizing(['logistics', 'quality'], $user->departments->pluck('key')->all());
        $this->assertNull(EntraCandidate::find($c->id));
        $this->assertTrue(AuditLog::where('action', 'user.created')->where('target_user_id', $user->id)->exists());
        $this->assertTrue(AuditLog::where('action', 'entra.candidate_approved')->where('target_user_id', $user->id)->exists());
    }

    public function test_approving_needs_someone_selected_and_a_role(): void
    {
        $admin = $this->admin();
        $c = $this->candidate();

        Livewire::actingAs($admin)->test(Entra::class)
            ->call('approve')->assertHasErrors(['selected'])
            ->set('selected', [(string) $c->id])->set('roleIds', [])->call('approve')->assertHasErrors(['roleIds']);

        $this->assertSame(1, User::count(), 'only the administrator exists');
        $this->assertNotNull(EntraCandidate::find($c->id));
    }

    public function test_people_who_are_already_here_are_skipped_not_duplicated(): void
    {
        $existing = $this->makeUser(['employee'], ['email' => 'dup@example.test']);
        $c = $this->candidate(['email' => 'dup@example.test', 'upn' => 'dup@example.test']);
        $admin = $this->admin();
        $before = User::count();

        Livewire::actingAs($admin)->test(Entra::class)->set('selected', [(string) $c->id])->call('approve');

        $this->assertSame($before, User::count(), 'nobody was added');
        $this->assertNull(EntraCandidate::find($c->id));
        $this->assertNull($existing->fresh()->microsoft_id);
    }

    public function test_ignored_people_can_be_restored(): void
    {
        $c = $this->candidate();
        $admin = $this->admin();

        $page = Livewire::actingAs($admin)->test(Entra::class)->set('selected', [(string) $c->id])->call('ignoreSelected');
        $this->assertSame('ignored', $c->fresh()->status);
        $this->assertSame($admin->id, $c->fresh()->decided_by_user_id);
        $this->assertTrue(AuditLog::where('action', 'entra.candidate_ignored')->exists());

        $page->set('tab', 'ignored')->assertSee($c->name)->call('restore', $c->id);
        $this->assertSame('pending', $c->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'entra.candidate_restored')->exists());
    }

    // ── Rules and suggestions ────────────────────────────────────────────────────

    public function test_a_department_rule_suggests_a_role_and_a_department_ignoring_case_and_accents(): void
    {
        $quality = $this->department('quality');
        EntraMapping::create(['source' => 'department', 'match' => 'ποιότητα', 'role_id' => $this->role('auditor')->id, 'department_id' => $quality->id]);

        $hit = app(EntraMapper::class)->suggest($this->candidate(['department_hint' => 'ΠΟΙΟΤΗΤΑ Παραγωγής']));
        $miss = app(EntraMapper::class)->suggest($this->candidate(['department_hint' => 'Finance']));

        $this->assertSame([$this->role('auditor')->id], $hit['roles']);
        $this->assertSame([$quality->id], $hit['departments']);
        $this->assertSame(['roles' => [], 'departments' => [], 'rules' => []], $miss);
    }

    public function test_without_a_rule_a_department_that_looks_like_ours_is_suggested(): void
    {
        $this->department('logistics');
        $it = $this->department('it');

        $this->assertSame([$it->id], app(EntraMapper::class)->suggest($this->candidate(['department_hint' => 'IT Department']))['departments']);
        $this->assertSame([], app(EntraMapper::class)->suggest($this->candidate(['department_hint' => null]))['departments']);
    }

    public function test_the_department_select_starts_at_the_suggestion_and_roles_from_rules_are_added_on_approval(): void
    {
        $quality = $this->department('quality');
        EntraMapping::create(['source' => 'department', 'match' => 'Quality', 'role_id' => $this->role('manager')->id, 'department_id' => $quality->id]);
        $c = $this->candidate(['department_hint' => 'Quality Assurance']);

        Livewire::actingAs($this->admin())->test(Entra::class)
            ->assertSet('rowDepartment.'.$c->id, $quality->id)
            ->assertSee(__('admin.entra.mapped_roles'))
            ->set('selected', [(string) $c->id])
            ->call('approve');

        $user = User::where('microsoft_id', $c->microsoft_id)->firstOrFail();
        $this->assertEqualsCanonicalizing(['employee', 'manager'], $user->roles->pluck('key')->all());
        $this->assertSame(['quality'], $user->departments->pluck('key')->all());
    }

    public function test_a_rule_never_gives_the_administrator_role_through_someone_who_is_not_one(): void
    {
        EntraMapping::create(['source' => 'department', 'match' => 'Management', 'role_id' => $this->role('admin')->id]);
        $a = $this->candidate(['department_hint' => 'Management']);
        $b = $this->candidate(['department_hint' => 'Management']);

        Livewire::actingAs($this->directoryManager())->test(Entra::class)->set('selected', [(string) $a->id])->call('approve');
        Livewire::actingAs($this->admin())->test(Entra::class)->set('selected', [(string) $b->id])->call('approve');

        $this->assertFalse(User::where('microsoft_id', $a->microsoft_id)->first()->isAdmin());
        $this->assertTrue(User::where('microsoft_id', $b->microsoft_id)->first()->isAdmin());
    }

    public function test_group_rules_read_groups_only_when_switched_on_and_never_block(): void
    {
        Cache::flush();
        config(['services.microsoft' => ['client_id' => 'c', 'client_secret' => 's', 'tenant' => 'tenant-guid']]);
        EntraMapping::create(['source' => 'group', 'match' => 'Plant Managers', 'role_id' => $this->role('manager')->id]);
        $c = $this->candidate();

        $graphStatus = 200;
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok']),
            'graph.microsoft.com/*' => function () use (&$graphStatus) {
                return Http::response($graphStatus === 200 ? ['value' => [['id' => 'g1', 'displayName' => 'Plant Managers']]] : [], $graphStatus);
            },
        ]);

        // Switched off: no Graph call at all, no suggestion.
        $this->assertSame([], app(EntraMapper::class)->suggest($c)['roles']);
        Http::assertNothingSent();

        app(Settings::class)->set('entra_sync', ['groups_enabled' => true]);
        $this->assertSame([$this->role('manager')->id], (new EntraMapper(app(Settings::class)))->suggest($c)['roles']);

        // The permission is missing: Graph answers 403. The suggestion is simply empty.
        $graphStatus = 403;
        $this->assertSame([], (new EntraMapper(app(Settings::class)))->suggest($c)['roles']);
    }

    public function test_rules_can_be_added_and_removed_and_are_audited(): void
    {
        $quality = $this->department('quality');

        $page = Livewire::actingAs($this->admin())->test(Entra::class)
            ->set('newMatch', 'Quality')->set('newRoleId', '')->set('newDepartmentId', '')
            ->call('addMapping')->assertHasErrors(['newRoleId']);
        $this->assertSame(0, EntraMapping::count());

        $page->set('newMatch', '')->set('newDepartmentId', $quality->id)->call('addMapping')->assertHasErrors(['newMatch']);
        $page->set('newMatch', ' Quality ')->call('addMapping')->assertHasNoErrors();

        $mapping = EntraMapping::firstOrFail();
        $this->assertSame('Quality', $mapping->match);
        $this->assertSame($quality->id, $mapping->department_id);
        $this->assertTrue(AuditLog::where('action', 'entra.mapping_added')->exists());

        $page->call('removeMapping', $mapping->id);
        $this->assertSame(0, EntraMapping::count());
        $this->assertTrue(AuditLog::where('action', 'entra.mapping_removed')->exists());
    }

    // ── Permissions inside the page ──────────────────────────────────────────────

    private function syncOnlyUser(): User
    {
        $role = Role::create(['key' => 'sync_only', 'name' => ['en' => 'Sync only']]);
        $role->setPermissions(['directory.sync']);
        $viewer = $this->makeUser(['employee']);
        $viewer->assignRole($role);

        return $viewer;
    }

    public function test_adding_people_needs_the_right_to_manage_people_too(): void
    {
        $c = $this->candidate();

        Livewire::actingAs($this->syncOnlyUser())->test(Entra::class)
            ->assertOk()->assertSee(__('admin.entra.needs_manage'))
            ->set('selected', [(string) $c->id])->call('approve')->assertForbidden();

        $this->assertSame('pending', $c->fresh()->status);
        $this->assertSame(1, User::count());
    }

    public function test_changing_rules_needs_the_right_to_manage_people_too(): void
    {
        Livewire::actingAs($this->syncOnlyUser())->test(Entra::class)
            ->set('newMatch', 'X')->set('newDepartmentId', $this->department('x')->id)->call('addMapping')->assertForbidden();

        $this->assertSame(0, EntraMapping::count());
    }

    public function test_people_who_may_only_sync_can_still_ignore_and_restore(): void
    {
        $c = $this->candidate();

        Livewire::actingAs($this->syncOnlyUser())->test(Entra::class)
            ->call('ignoreSelected')->assertHasErrors(['selected'])
            ->set('selected', [(string) $c->id])->call('ignoreSelected')->assertHasNoErrors();

        $this->assertSame('ignored', $c->fresh()->status);
    }

    public function test_only_an_administrator_hands_out_the_administrator_role(): void
    {
        $c = $this->candidate();
        $adminRole = $this->role('admin');

        Livewire::actingAs($this->directoryManager())->test(Entra::class)
            ->set('selected', [(string) $c->id])->set('roleIds', [$adminRole->id])->call('approve')->assertForbidden();
        $this->assertNull(User::where('microsoft_id', $c->microsoft_id)->first());

        Livewire::actingAs($this->directoryManager())->test(Entra::class)
            ->set('newMatch', 'Boss')->set('newRoleId', $adminRole->id)->call('addMapping')->assertForbidden();

        Livewire::actingAs($this->admin())->test(Entra::class)
            ->set('selected', [(string) $c->id])->set('roleIds', [$adminRole->id])->call('approve');
        $this->assertTrue(User::where('microsoft_id', $c->microsoft_id)->first()->isAdmin());
    }

    // ── The sync ─────────────────────────────────────────────────────────────────

    private function directory(array $accounts): void
    {
        Cache::flush();
        config(['services.microsoft' => ['client_id' => 'c', 'client_secret' => 's', 'tenant' => 'tenant-guid']]);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok']),
            'graph.microsoft.com/*' => Http::response(['value' => array_map(fn ($a) => $a + [
                'accountEnabled' => true, 'assignedLicenses' => [['skuId' => 'x']], 'userType' => 'Member',
            ], $accounts)]),
        ]);
    }

    public function test_a_test_run_shows_the_report_and_changes_nothing(): void
    {
        $this->directory([['id' => 'm1', 'displayName' => 'Brand New', 'mail' => 'new@example.test', 'userPrincipalName' => 'new@example.test']]);

        Livewire::actingAs($this->admin())->test(Entra::class)
            ->call('runSync', true)
            ->assertSet('syncError', null)
            ->assertSee('Brand New <new@example.test>')
            ->assertSee(__('admin.entra.dry_run_note'));

        $this->assertSame(0, EntraCandidate::count());
    }

    public function test_a_real_run_queues_new_people_and_the_list_updates(): void
    {
        $this->directory([['id' => 'm1', 'displayName' => 'Brand New', 'mail' => 'new@example.test', 'userPrincipalName' => 'new@example.test', 'department' => 'Quality']]);
        app(Settings::class)->set('entra_sync', ['enabled' => true]);

        Livewire::actingAs($this->admin())->test(Entra::class)
            ->call('runSync', false)
            ->assertSee('Brand New')
            ->assertSee('Quality');

        $this->assertSame(1, EntraCandidate::pending()->count());
    }

    public function test_a_real_run_needs_the_sync_to_be_switched_on(): void
    {
        $this->directory([]);

        Livewire::actingAs($this->admin())->test(Entra::class)
            ->call('runSync', false)
            ->assertSet('syncError', __('admin.entra.enable_first'));
    }

    public function test_a_failing_directory_shows_a_readable_message(): void
    {
        config(['services.microsoft' => ['client_id' => 'c', 'client_secret' => 's', 'tenant' => 'tenant-guid']]);
        Cache::flush();
        Http::fake(['login.microsoftonline.com/*' => Http::response(['access_token' => 'tok']), 'graph.microsoft.com/*' => Http::response([], 403)]);

        Livewire::actingAs($this->admin())->test(Entra::class)
            ->call('runSync', true)
            ->assertSet('syncError', __('admin.entra.errors.permission'));
    }

    public function test_the_safety_brake_can_be_overridden_with_force(): void
    {
        foreach (range(1, 12) as $i) {
            $this->makeUser(['employee'], ['email' => "p$i@example.test", 'microsoft_id' => "id$i"]);
        }
        app(Settings::class)->set('entra_sync', ['enabled' => true]);
        $this->directory([['id' => 'id1', 'displayName' => 'P1', 'mail' => 'p1@example.test', 'userPrincipalName' => 'p1@example.test']]);

        $page = Livewire::actingAs($this->admin())->test(Entra::class)->call('runSync', false);
        $this->assertSame(13, User::where('is_active', true)->count(), 'the brake kept everyone');
        $page->assertSee(__('admin.entra.force'));

        $page->call('runSync', false, true);
        $this->assertSame(2, User::where('is_active', true)->count(), 'p1 stays; the administrator is never touched');
    }

    public function test_sync_settings_are_saved_and_audited(): void
    {
        Livewire::actingAs($this->admin())->test(Entra::class)
            ->set('syncEnabled', true)->set('groupsEnabled', true)->set('exclusions', "shared-*\r\nrobot@*")
            ->call('saveSync')->assertHasNoErrors();

        app(Settings::class)->flush();
        $this->assertTrue(setting('entra_sync.enabled'));
        $this->assertTrue(setting('entra_sync.groups_enabled'));
        $this->assertSame("shared-*\nrobot@*", setting('entra_sync.exclusions'));
        $this->assertTrue(AuditLog::where('action', 'entra.settings_changed')->exists());
    }
}
