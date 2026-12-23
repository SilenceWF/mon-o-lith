<?php

namespace Tests\Feature;

use App\Livewire\Admin\Apps;
use App\Models\AuditLog;
use App\Models\HubApp;
use App\Models\User;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DirectoryAppsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        app()->setLocale('en'); // the suite runs with the .env locale (Greek); these tests read English labels
    }

    /** Browse as a visitor: the admin who edited the tiles is still signed in on the test's guard. */
    private function asVisitor(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function page()
    {
        $this->admin = $this->makeUser(['admin']);

        return Livewire::actingAs($this->admin)->test(Apps::class);
    }

    private ?User $admin = null;

    private function newLink($page, string $name, string $url = 'https://wiki.example.test')
    {
        return $page->call('create')->set('names.en', $name)->set('url', $url);
    }

    public function test_the_page_and_every_action_need_apps_manage(): void
    {
        $tile = HubApp::create(['key' => 't', 'kind' => 'link', 'name' => ['en' => 'T'], 'url' => 'https://t.test', 'sort_order' => 1]);
        Livewire::actingAs($this->makeUser(['employee']))->test(Apps::class)->assertForbidden();
        Livewire::actingAs($this->makeUser(['auditor']))->test(Apps::class)->assertForbidden();

        $outsider = $this->makeUser(['auditor']);
        foreach ([['create'], ['edit', $tile->id], ['save'], ['delete'], ['toggle', $tile->id], ['reorder', $tile->id, 0], ['move', $tile->id, 'down'], ['pickIcon', 'bxs-truck']] as $call) {
            $page = $this->page();
            $this->actingAs($outsider);
            $page->call(...$call)->assertForbidden();
        }
        $this->assertTrue($tile->fresh()->is_enabled);
    }

    public function test_a_link_tile_is_created_and_appears_on_the_home_page_for_signed_in_people(): void
    {
        $this->newLink($this->page(), 'Company Wiki')->set('icon', 'bx-book-open')->set('descriptions.en', 'Handbooks')
            ->call('save')->assertHasNoErrors()->assertSet('editing', false);

        $tile = HubApp::where('key', 'company-wiki')->first();
        $this->assertSame('link', $tile->kind);
        $this->assertSame('bx-book-open', $tile->icon);
        $this->assertSame('https://wiki.example.test', $tile->url);
        $this->assertTrue(AuditLog::where('action', 'app.created')->exists());

        $this->asVisitor()->get('/')->assertDontSee('Company Wiki');
        $this->actingAs($this->makeUser(['employee']))->get('/')->assertSee('Company Wiki')->assertSee('Handbooks')->assertSee('https://wiki.example.test', false);
    }

    public function test_visibility_decides_who_sees_the_tile_on_the_home_page(): void
    {
        $page = $this->page();
        $this->newLink($page, 'Open Tile')->set('visibility', 'public')->call('save')->assertHasNoErrors();
        $this->newLink($page, 'Audit Tile')->set('visibility', 'permission')->set('permission', 'audit.view')->call('save')->assertHasNoErrors();
        $this->newLink($page, 'Staff Tile')->set('visibility', 'auth')->call('save')->assertHasNoErrors();
        $this->asVisitor()->get('/')->assertSee('Open Tile')->assertDontSee('Audit Tile')->assertDontSee('Staff Tile');
        $this->actingAs($this->makeUser(['employee']))->get('/')->assertSee('Open Tile')->assertSee('Staff Tile')->assertDontSee('Audit Tile');
        $this->actingAs($this->makeUser(['auditor']))->get('/')->assertSee('Audit Tile');
    }

    public function test_a_tile_can_be_switched_off_and_on_from_the_list(): void
    {
        $tile = HubApp::create(['key' => 't', 'kind' => 'link', 'name' => ['en' => 'Switchable'], 'url' => 'https://t.test', 'visibility' => 'public', 'sort_order' => 1]);
        $page = $this->page();

        $page->call('toggle', $tile->id);
        $this->assertFalse($tile->fresh()->is_enabled);
        $this->asVisitor()->get('/')->assertDontSee('Switchable');

        $this->actingAs($this->admin);
        $page->call('toggle', $tile->id);
        $this->assertTrue($tile->fresh()->is_enabled);
        $this->assertTrue(AuditLog::where('action', 'app.disabled')->exists() && AuditLog::where('action', 'app.enabled')->exists());
    }

    public function test_links_must_be_http_https_or_relative_and_a_name_is_needed(): void
    {
        $page = $this->page();

        $this->newLink($page, 'X', 'javascript:alert(1)')->call('save')->assertHasErrors('url');
        $this->newLink($page, 'X', 'ftp://files.test')->call('save')->assertHasErrors('url');
        $this->newLink($page, 'X', '')->call('save')->assertHasErrors('url');
        $page->call('create')->set('url', 'https://ok.test')->call('save')->assertHasErrors('names');
        $this->newLink($page, 'Relative', '/rooms')->call('save')->assertHasNoErrors();
        $this->newLink($page, 'Secure', 'https://ok.test/path?x=1')->call('save')->assertHasNoErrors();
        $this->assertSame(2, HubApp::count());
    }

    public function test_the_icon_must_exist_and_a_permission_is_required_for_permission_tiles(): void
    {
        $page = $this->page();

        $this->newLink($page, 'X')->set('icon', 'not-a-real-icon')->call('save')->assertHasErrors('icon');
        $this->newLink($page, 'X')->set('icon', 'bxs-truck')->set('visibility', 'permission')->set('permission', '')->call('save')->assertHasErrors('permission');
        $this->newLink($page, 'X')->set('icon', 'bxs-truck')->set('visibility', 'permission')->set('permission', 'made.up')->call('save')->assertHasErrors('permission');
        $this->newLink($page, 'X')->set('icon', 'bxs-truck')->set('visibility', 'nobody')->call('save')->assertHasErrors('visibility');
        $this->newLink($page, 'X')->set('icon', 'bxs-truck')->set('customColor', true)->set('color', 'red')->call('save')->assertHasErrors('color');
        $this->assertSame(0, HubApp::count());
    }

    public function test_the_icon_picker_searches_and_picks(): void
    {
        $page = $this->page()->call('create');

        $page->set('iconQuery', 'bxs-truck')->assertSee('title="bxs-truck"', false)->call('pickIcon', 'bxs-truck')->assertSet('icon', 'bxs-truck');
        $page->call('pickIcon', '../../etc/passwd')->assertSet('icon', 'bxs-truck');
    }

    public function test_a_coming_soon_tile_has_no_link_and_shows_on_the_home_page(): void
    {
        $page = $this->page()->call('create')->set('kind', 'soon')->set('names.en', 'Expenses')->set('url', 'https://ignored.test')->set('visibility', 'public');
        $page->call('save')->assertHasNoErrors();

        $tile = HubApp::where('key', 'expenses')->first();
        $this->assertNull($tile->url, 'only link tiles keep a URL');
        $this->assertNull($tile->href());
        $this->asVisitor()->get('/')->assertSee('Expenses');
    }

    public function test_a_coming_soon_tile_can_become_a_link_later_and_back(): void
    {
        $tile = HubApp::create(['key' => 'expenses', 'kind' => 'soon', 'name' => ['en' => 'Expenses'], 'visibility' => 'public', 'sort_order' => 1]);
        $page = $this->page();

        $page->call('edit', $tile->id)->assertDontSee('Hub module')->set('kind', 'link')->call('save')->assertHasErrors('url');
        $page->set('url', 'https://expenses.example.test')->call('save')->assertHasNoErrors();
        $this->assertSame(['link', 'https://expenses.example.test'], [$tile->fresh()->kind, $tile->fresh()->url]);
        $this->asVisitor()->get('/')->assertSee('https://expenses.example.test', false);

        $this->actingAs($this->admin);
        $page->call('edit', $tile->id)->set('kind', 'soon')->call('save')->assertHasNoErrors();
        $this->assertSame(['soon', null], [$tile->fresh()->kind, $tile->fresh()->url]);
    }

    public function test_a_module_tile_stays_one_and_no_other_tile_becomes_one(): void
    {
        $module = HubApp::create(['key' => 'rooms', 'kind' => 'native', 'name' => ['en' => 'Rooms'], 'sort_order' => 1]);
        $link = HubApp::create(['key' => 'wiki', 'kind' => 'link', 'name' => ['en' => 'Wiki'], 'url' => 'https://wiki.example.test', 'sort_order' => 2]);
        $page = $this->page();

        $page->call('edit', $module->id)->set('kind', 'link')->set('url', 'https://elsewhere.example.test')->call('save')->assertHasNoErrors();
        $this->assertSame(['native', null], [$module->fresh()->kind, $module->fresh()->url]);
        $page->call('edit', $link->id)->set('kind', 'native')->call('save')->assertHasNoErrors();
        $this->assertSame('link', $link->fresh()->kind);
    }

    public function test_a_native_tile_can_only_point_at_a_module_that_exists(): void
    {
        $this->page()->call('create')->set('kind', 'native')->set('names.en', 'Ghost')->set('key', 'ghost')->call('save')->assertHasErrors('key');
        $this->assertSame(0, HubApp::count());
    }

    public function test_a_native_tile_can_be_made_for_a_module_with_a_page_once(): void
    {
        $module = collect(app(ModuleRegistry::class)->all())->first(fn ($m) => $m->key() !== 'core' && $m->homeRoute() !== null);
        if (! $module) {
            $this->markTestSkipped('No module with a page is installed.');
        }
        $page = $this->page();

        $page->call('create')->set('kind', 'native')->set('names.en', 'Module')->set('key', $module->key())->call('save')->assertHasNoErrors();
        $this->assertSame('native', HubApp::where('key', $module->key())->value('kind'));

        $page->call('create')->set('kind', 'native')->set('names.en', 'Again')->set('key', $module->key())->call('save')->assertHasErrors('key');
    }

    public function test_keys_are_generated_unique_and_never_change(): void
    {
        $page = $this->page();
        $this->newLink($page, 'Wiki')->call('save')->assertHasNoErrors();
        $this->newLink($page, 'Wiki', 'https://other.test')->call('save')->assertHasNoErrors();
        $tile = HubApp::where('key', 'wiki')->first();

        $page->call('edit', $tile->id)->set('key', 'hijack')->set('names.en', 'Wiki 1')->call('save');

        $this->assertSame(['wiki', 'wiki-2'], HubApp::orderBy('id')->pluck('key')->all());
        $this->assertSame('Wiki 1', $tile->fresh()->label());
    }

    public function test_the_order_set_here_is_the_order_on_the_home_page(): void
    {
        $a = HubApp::create(['key' => 'a', 'kind' => 'link', 'name' => ['en' => 'Alpha Tile'], 'url' => 'https://a.test', 'visibility' => 'public', 'sort_order' => 1]);
        $b = HubApp::create(['key' => 'b', 'kind' => 'link', 'name' => ['en' => 'Bravo Tile'], 'url' => 'https://b.test', 'visibility' => 'public', 'sort_order' => 2]);
        $page = $this->page();

        $this->asVisitor()->get('/')->assertSeeInOrder(['Alpha Tile', 'Bravo Tile']);
        $this->actingAs($this->admin);
        $page->call('reorder', $b->id, 0);
        $this->assertSame(['b', 'a'], HubApp::orderBy('sort_order')->pluck('key')->all());
        $this->asVisitor()->get('/')->assertSeeInOrder(['Bravo Tile', 'Alpha Tile']);
        $this->actingAs($this->admin);
        $page->call('move', $b->id, 'down');
        $this->assertSame(['a', 'b'], HubApp::orderBy('sort_order')->pluck('key')->all());
    }

    public function test_deleting_a_tile_removes_it_and_is_audited(): void
    {
        $tile = HubApp::create(['key' => 't', 'kind' => 'link', 'name' => ['en' => 'Bye'], 'url' => 'https://t.test', 'visibility' => 'public', 'sort_order' => 1]);

        $this->page()->call('edit', $tile->id)->call('delete');

        $this->assertNull(HubApp::find($tile->id));
        $this->assertTrue(AuditLog::where('action', 'app.deleted')->exists());
        $this->asVisitor()->get('/')->assertDontSee('Bye');
    }

    public function test_the_live_preview_matches_what_is_typed(): void
    {
        $this->newLink($this->page(), 'Draft Name')->set('icon', 'bxs-truck')->set('customColor', true)->set('color', '#ff0000')
            ->assertSee('Draft Name')->assertSee('#ff0000', false);
    }
}
