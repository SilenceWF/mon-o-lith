<?php

namespace Tests\Feature;

use App\Models\HubApp;
use App\Models\User;
use App\Packs\PackLoader;
use App\Services\ModuleTiles;
use App\Support\Navigation;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function nav(?User $user): array
    {
        return app(Navigation::class)->grouped($user);
    }

    public function test_the_rail_has_home_on_top_groups_in_the_middle_and_the_gear_at_the_bottom(): void
    {
        $nav = $this->nav($this->makeUser(['admin']));

        $this->assertSame(['home'], array_map(fn ($i) => $i->route, $nav['top']));
        $this->assertSame(['admin.home'], array_map(fn ($i) => $i->route, $nav['bottom']));
        $this->assertSame(['workspace', 'company'], array_keys($nav['groups']), 'workspace first, then company');
        $this->assertContains('rooms.index', array_map(fn ($i) => $i->route, $nav['groups']['workspace']));
        $this->assertContains('planner.todos', array_map(fn ($i) => $i->route, $nav['groups']['workspace']));
        $this->assertSame(['assets.index', 'visitors.index', 'people.index'], array_map(fn ($i) => $i->route, $nav['groups']['company']));
    }

    public function test_visitors_only_get_what_is_public_and_empty_groups_do_not_appear(): void
    {
        $nav = $this->nav(null);

        $this->assertSame(['home'], array_map(fn ($i) => $i->route, $nav['top']));
        $this->assertSame([], $nav['bottom']);
        $this->assertSame(['workspace'], array_keys($nav['groups']));
        $this->assertSame(['rooms.index'], array_map(fn ($i) => $i->route, $nav['groups']['workspace']));
    }

    public function test_the_page_carries_the_rail_with_its_groups_and_the_gear_in_the_bottom_part(): void
    {
        $html = $this->actingAs($this->makeUser(['admin'], ['locale' => 'en']))->get('/')->getContent();

        $this->assertStringContainsString('class="dock"', $html);
        $this->assertMatchesRegularExpression('/dock-group-title[^>]*>\s*Workspace/', $html);
        $this->assertMatchesRegularExpression('/dock-bottom.*Administration/s', $html);
    }

    public function test_every_native_module_gets_its_tile_once_and_a_deleted_one_stays_deleted(): void
    {
        HubApp::whereIn('key', ['planner', 'assets'])->delete();
        app(Settings::class)->set('tiles_offered', []);

        $this->assertSame(2, app(ModuleTiles::class)->offer());
        $tile = HubApp::where('key', 'assets')->firstOrFail();
        $this->assertSame(['native', 'permission', 'assets.view', 'bx-laptop'], [$tile->kind, $tile->visibility, $tile->permission, $tile->icon]);
        $this->assertSame('Equipment and vehicles', $tile->name['en']);
        $this->assertNotSame('', $tile->name['el']);

        $this->assertSame(0, app(ModuleTiles::class)->offer(), 'offered once');
        $tile->delete();
        $this->assertSame(0, app(ModuleTiles::class)->offer());
        $this->assertNull(HubApp::where('key', 'assets')->first(), 'an administrator who deleted it keeps it deleted');
    }

    public function test_an_existing_tile_is_left_alone(): void
    {
        $rooms = HubApp::where('key', 'rooms')->firstOrFail();
        $rooms->update(['is_enabled' => false, 'sort_order' => 99]);
        app(Settings::class)->set('tiles_offered', []);

        app(ModuleTiles::class)->offer();

        $this->assertSame([false, 99], [$rooms->fresh()->is_enabled, $rooms->fresh()->sort_order]);
        $this->assertSame(1, HubApp::where('key', 'rooms')->count());
    }

    public function test_the_sync_command_offers_missing_tiles(): void
    {
        HubApp::where('key', 'planner')->delete();
        app(Settings::class)->set('tiles_offered', []);

        $this->artisan('hub:sync-roles')->expectsOutputToContain('Added 1 launcher tile')->assertSuccessful();

        $this->assertNotNull(HubApp::where('key', 'planner')->first());
    }

    public function test_installing_a_pack_that_does_not_list_a_module_still_gives_it_a_tile(): void
    {
        HubApp::where('key', 'assets')->delete();
        app(Settings::class)->set('tiles_offered', []);

        app(PackLoader::class)->install(base_path('packs/demo'));

        $this->assertNotNull(HubApp::where('key', 'assets')->first());
    }
}
