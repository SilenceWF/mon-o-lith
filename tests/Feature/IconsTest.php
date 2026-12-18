<?php

namespace Tests\Feature;

use App\Models\HubApp;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Support\IconCatalog;
use App\Support\Icons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class IconsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_translated_lucide_name_points_at_an_icon_that_exists(): void
    {
        foreach (Icons::legacy() as $lucide => $boxicon) {
            $this->assertContains($boxicon, Icons::all(), "$lucide => $boxicon");
        }
    }

    public function test_names_are_resolved_in_every_spelling(): void
    {
        $this->assertSame('bx-calendar', Icons::canonical('bx-calendar'));
        $this->assertSame('bxs-truck', Icons::canonical('BXS-TRUCK '));
        $this->assertSame('bx-calendar', Icons::canonical('calendar-days'), 'an old Lucide name');
        $this->assertSame('bx-envelope', Icons::canonical('envelope'), 'a Boxicons name without its prefix');
        $this->assertNull(Icons::canonical('no-such-icon'));
        $this->assertNull(Icons::canonical(''));
        $this->assertNull(Icons::canonical(null));
    }

    public function test_the_helper_draws_the_icon_in_the_colour_of_the_text_and_never_fails(): void
    {
        $svg = icon_svg('bx-search', 'size-4');
        $this->assertStringContainsString('fill="currentColor"', $svg);
        $this->assertStringContainsString('size-4', $svg);
        $this->assertSame(icon_svg('search'), icon_svg('bx-search'));
        $this->assertSame(icon_svg(Icons::FALLBACK), icon_svg('definitely-unknown'));
        $this->assertNotSame('', icon_svg(null));
    }

    public function test_the_picker_finds_icons_by_name_with_or_without_the_prefix(): void
    {
        $this->assertContains('bx-calendar', IconCatalog::search('calendar'));
        $this->assertContains('bx-calendar', IconCatalog::search('bx-calendar'));
        $this->assertContains('bxs-truck', IconCatalog::search('truck'));
        $this->assertNotEmpty(IconCatalog::search(''), 'popular choices before anyone types');
        foreach (IconCatalog::search('') as $name) {
            $this->assertTrue(IconCatalog::exists($name), $name);
        }
    }

    private function packWithIcon(string $icon): string
    {
        $dir = sys_get_temp_dir().'/pack-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($dir);
        file_put_contents("$dir/pack.yaml", "slug: t\ncompany: { name: T }\nlocales: [en]\n");
        file_put_contents("$dir/apps.yaml", "- { key: x, kind: soon, name: X, icon: $icon }\n");
        file_put_contents("$dir/people.csv", "name,email,roles,departments,job_title,password\nAnn,ann@example.test,admin,,,\n");

        return $dir;
    }

    public function test_a_pack_with_an_unknown_icon_is_refused_in_plain_words(): void
    {
        try {
            app(PackLoader::class)->install($this->packWithIcon('nope-not-an-icon'));
            $this->fail('expected the pack to be refused');
        } catch (PackException $e) {
            $this->assertStringContainsString("icon 'nope-not-an-icon' is not a Boxicons icon", implode(' ', $e->errors));
        }
    }

    public function test_a_pack_with_an_old_lucide_name_is_stored_with_the_boxicons_name(): void
    {
        app(PackLoader::class)->install($this->packWithIcon('graduation-cap'));

        $this->assertSame('bxs-graduation', HubApp::where('key', 'x')->value('icon'));
    }

    public function test_the_migration_renames_saved_tiles(): void
    {
        $this->installDemo();
        HubApp::query()->update(['icon' => 'calendar-days']);

        (require base_path('database/migrations/0001_08_02_000000_use_boxicons_names.php'))->up();

        $this->assertSame(['bx-calendar'], HubApp::query()->pluck('icon')->unique()->values()->all());
    }
}
