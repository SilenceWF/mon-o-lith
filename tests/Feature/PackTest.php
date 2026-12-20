<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\HubApp;
use App\Models\Role;
use App\Models\User;
use App\Packs\PackException;
use App\Packs\PackLoader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PackTest extends TestCase
{
    use RefreshDatabase;

    private function pack(array $files): string
    {
        $dir = sys_get_temp_dir().'/pack-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($dir);
        $files += ['pack.yaml' => "slug: t\ncompany: { name: T }\nlocales: [en]\n"];
        foreach ($files as $name => $content) {
            File::ensureDirectoryExists(dirname("$dir/$name"));
            file_put_contents("$dir/$name", $content);
        }

        return $dir;
    }

    /** @return string[] */
    private function problems(array $files): array
    {
        try {
            app(PackLoader::class)->read($this->pack($files));
        } catch (PackException $e) {
            return $e->errors;
        }

        return [];
    }

    public function test_the_skeleton_and_the_demo_are_valid(): void
    {
        $this->assertSame([], $this->problemsOf(base_path('packs/_skeleton')));
        $this->assertSame([], $this->problemsOf(base_path('packs/demo')));
    }

    private function problemsOf(string $path): array
    {
        try {
            app(PackLoader::class)->read($path);
        } catch (PackException $e) {
            return $e->errors;
        }

        return [];
    }

    public function test_installing_the_demo_creates_the_company(): void
    {
        $this->installDemo();

        $this->assertSame(4, Department::count());
        $this->assertSame(10, HubApp::count()); // the pack's tiles plus one for each native module
        $this->assertSame(6, User::count());
        $this->assertTrue(Role::where('key', 'people_viewer')->exists());
        $this->assertSame('Helios Foods', setting('company.name'));
        $this->assertSame('helios-dawn', setting('branding.backgrounds.default'));

        $manager = User::where('email', 'manager@helios-foods.example')->first();
        $this->assertTrue($manager->can('users.view', Department::where('key', 'quality')->first()));
        $this->assertFalse($manager->can('users.view'));
    }

    public function test_the_pack_can_bring_a_second_logo_for_the_dark_theme(): void
    {
        $this->installDemo();

        $this->get('/brand/logo')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->get('/brand/logo-dark')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->get('/')->assertSee('logo-light', false)->assertSee('logo-dark', false);
    }

    public function test_installing_twice_changes_nothing(): void
    {
        $this->installDemo();
        $this->installDemo();

        $this->assertSame(4, Department::count());
        $this->assertSame(10, HubApp::count()); // the pack's tiles plus one for each native module
        $this->assertSame(6, User::count());
        $this->assertSame(2, User::where('email', 'manager@helios-foods.example')->first()->roles()->count());
    }

    public function test_reinstalling_never_removes_roles_or_changes_edited_permissions(): void
    {
        $this->installDemo();
        $role = Role::where('key', 'people_viewer')->first();
        $role->setPermissions([]);
        $employee = User::where('email', 'employee@helios-foods.example')->first();
        $employee->assignRole('auditor');

        $this->installDemo();

        $this->assertSame([], $role->fresh()->permissions(), 'an administrator edited this role');
        $this->assertTrue($employee->fresh()->hasRole('auditor'), 'roles added by hand stay');
    }

    public function test_a_pack_for_a_hub_without_an_administrator_must_name_one(): void
    {
        $none = $this->problems(['people.csv' => "name,email,roles,departments,job_title,password\nAnn,ann@example.test,employee,,,\n"]);
        $this->assertCount(1, $none);
        $this->assertStringContainsString('no administrator', $none[0]);

        // Only a company-wide administrator counts, not an administrator "for a department".
        $this->assertNotSame([], $this->problems(['people.csv' => "name,email,roles,departments,job_title,password\nAnn,ann@example.test,admin@it,,,\n",
            'departments.yaml' => "- { key: it, name: IT }\n"]));

        $this->assertSame([], $this->problems(['people.csv' => "name,email,roles,departments,job_title,password\nAnn,ann@example.test,admin,,,\n"]));
    }

    public function test_a_hub_that_already_has_an_administrator_needs_none_in_the_pack(): void
    {
        $admin = $this->makeUser(['admin']);

        $this->assertSame([], $this->problems([]));

        $admin->forceFill(['is_active' => false])->save();
        $this->assertNotSame([], $this->problems([]), 'a deactivated administrator cannot run the Hub');
    }

    public function test_problems_are_listed_in_plain_words(): void
    {
        $problems = $this->problems([
            'pack.yaml' => "slug: 'Bad Slug'\ncompany: { name: T }\nlocales: [en]\nbranding:\n  colors: { primary: red }\n  glass: { blur: 99 }\n  style: neon\n",
            'departments.yaml' => "- { key: a, name: A }\n- { key: a, name: B }\n",
            'roles.yaml' => "- { key: admin, name: X }\n- { key: r, name: R, permissions: [nope.nope] }\n",
            'apps.yaml' => "- { key: l, kind: link, name: L }\n- { key: n, kind: native, name: N }\n- { key: p, name: P, kind: soon, visibility: permission }\n",
            'people.csv' => "name,email,roles,departments\nAnn,ann@example.test,ghost@nowhere,zzz\nAnn,ann@example.test,,\n",
        ]);
        $text = implode("\n", $problems);

        foreach (['slug', 'primary', 'glass.blur', 'branding.style', "duplicate key 'a'", "'admin' role is built in", "unknown permission 'nope.nope'",
            "needs a 'url'", "no module 'n'", "needs a known 'permission'", "unknown role 'ghost'", "unknown department 'nowhere'", "unknown department 'zzz'", 'appears twice'] as $needle) {
            $this->assertStringContainsString($needle, $text, $needle);
        }
    }

    public function test_a_zip_with_path_traversal_is_refused(): void
    {
        $zipPath = sys_get_temp_dir().'/evil-'.bin2hex(random_bytes(3)).'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addFromString('../evil.txt', 'x');
        $zip->close();

        $this->expectException(PackException::class);
        app(PackLoader::class)->read($zipPath);
    }

    public function test_pack_install_command_reports_problems(): void
    {
        $dir = $this->pack(['departments.yaml' => "- { key: 'Bad Key', name: A }\n"]);

        $this->artisan('pack:install', ['path' => $dir, '--validate-only' => true])->assertFailed();
        $this->artisan('pack:install', ['path' => base_path('packs/demo'), '--validate-only' => true])->assertSuccessful();
    }

    private function packWithLogo(string $logo, array $extra = []): array
    {
        $dir = $this->pack(['pack.yaml' => "slug: t\ncompany: { name: T }\nlocales: [en]\nbranding:\n  logo: '$logo'\n"] + $extra);

        return [$dir, $this->problemsOf($dir)];
    }

    public function test_a_pack_cannot_publish_files_from_outside_itself(): void
    {
        $secret = base_path('.env.example');
        foreach (['../../../../../../'.ltrim($secret, '/'), $secret, '..\\..\\x.png', 'branding/../../x.png', 'C:\\Windows\\win.ini'] as $logo) {
            [, $problems] = $this->packWithLogo($logo);
            $this->assertNotEmpty($problems, $logo);
            $this->assertStringContainsString('branding.logo', implode(' ', $problems), $logo);
        }
    }

    public function test_a_symlink_leading_out_of_the_pack_is_refused(): void
    {
        [$dir] = $this->packWithLogo('branding/logo.png');
        File::ensureDirectoryExists("$dir/branding");
        symlink(base_path('.env.example'), "$dir/branding/logo.png");

        $this->assertNotEmpty($this->problemsOf($dir));
    }

    public function test_pack_logos_must_be_real_images_of_an_allowed_type(): void
    {
        [$dir] = $this->packWithLogo('branding/logo.svg', ['branding/logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>']);
        $this->assertStringContainsString('script', strtolower(implode(' ', $this->problemsOf($dir))));

        [$dir] = $this->packWithLogo('branding/logo.php', ['branding/logo.php' => '<?php echo 1;']);
        $this->assertStringContainsString('must be one of', implode(' ', $this->problemsOf($dir)));

        [$dir] = $this->packWithLogo('branding/logo.png', ['branding/logo.png' => 'not really a png']);
        $this->assertStringContainsString('not a valid image', implode(' ', $this->problemsOf($dir)));
    }

    public function test_a_pack_background_cannot_escape_the_pack_either(): void
    {
        $dir = $this->pack(['pack.yaml' => "slug: t\ncompany: { name: T }\nlocales: [en]\nbranding:\n  backgrounds:\n    images:\n      - { key: x, name: X, file: ../../../../etc/hostname }\n"]);

        $this->assertStringContainsString('inside the pack', implode(' ', $this->problemsOf($dir)));
    }

    public function test_a_zip_that_unpacks_to_something_huge_is_refused(): void
    {
        $zipPath = sys_get_temp_dir().'/bomb-'.bin2hex(random_bytes(3)).'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addFromString('pack.yaml', "slug: t\ncompany: { name: T }\nlocales: [en]\n");
        $zip->addFromString('big.bin', str_repeat('0', 60 * 1024 * 1024)); // compresses to a few KB
        $zip->close();

        $this->expectException(PackException::class);
        app(PackLoader::class)->read($zipPath);
    }
}
