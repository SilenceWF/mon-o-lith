<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** `pack:new`: a company starts its pack from the skeleton and gets something valid to edit. */
class PackNewTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'zz-test-pack';

    protected function setUp(): void
    {
        parent::setUp();
        File::deleteDirectory(base_path('packs/'.self::SLUG));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path('packs/'.self::SLUG));
        parent::tearDown();
    }

    private function make(array $options = []): PendingCommand
    {
        return $this->artisan('pack:new', array_merge(['slug' => self::SLUG, '--name' => 'Acme', '--admin-name' => 'Anna Admin', '--admin-email' => 'anna@acme.test'], $options));
    }

    public function test_it_creates_a_valid_pack_with_the_company_filled_in(): void
    {
        $this->make()->expectsOutputToContain('it is a valid pack')->assertSuccessful();

        $dir = base_path('packs/'.self::SLUG);
        foreach (['pack.yaml', 'departments.yaml', 'roles.yaml', 'apps.yaml', 'rooms.yaml', 'assets.yaml', 'people.csv', 'branding/logo.svg'] as $file) {
            $this->assertFileExists("$dir/$file");
        }
        $manifest = file_get_contents("$dir/pack.yaml");
        $this->assertStringContainsString('slug: '.self::SLUG, $manifest);
        $this->assertStringContainsString('name: "Acme"', $manifest);
        $this->assertStringContainsString('locales: [en]', $manifest);
        $this->assertStringContainsString('contact_email: anna@acme.test', $manifest);
        $this->assertStringNotContainsString("\n  frameworks:", $manifest, 'no compliance claim is made for a company that has not said so');
        $this->assertStringContainsString("\"Anna Admin\",anna@acme.test,admin,it*,\"IT Manager\",\n", file_get_contents("$dir/people.csv"));

        $this->artisan('pack:install', ['path' => $dir, '--validate-only' => true])->expectsOutputToContain('Pack is valid.')->assertSuccessful();
    }

    public function test_the_new_pack_can_be_installed_and_its_administrator_can_sign_in(): void
    {
        $this->make()->assertSuccessful();
        $this->artisan('pack:install', ['path' => base_path('packs/'.self::SLUG)])->assertSuccessful();

        $admin = User::where('email', 'anna@acme.test')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertSame('Acme', setting('company.name'));
        $this->artisan('user:password', ['email' => 'anna@acme.test', 'password' => 'a long password'])->assertSuccessful();
    }

    public function test_every_chosen_language_gets_a_text_and_the_default_can_be_greek(): void
    {
        $this->make(['--locales' => 'el,en', '--default-locale' => 'el', '--legal-name' => 'Acme A.E.', '--timezone' => 'Europe/Athens'])->assertSuccessful();

        $dir = base_path('packs/'.self::SLUG);
        $this->assertStringContainsString('locales: [el, en]', file_get_contents("$dir/pack.yaml"));
        $this->assertStringContainsString('default_locale: el', file_get_contents("$dir/pack.yaml"));
        $this->assertStringContainsString('hub_name: { el: "Acme Hub", en: "Acme Hub" }', file_get_contents("$dir/pack.yaml"));
        $this->assertStringContainsString('legal_name: "Acme A.E."', file_get_contents("$dir/pack.yaml"));
        $this->assertStringContainsString('name: { el: "Meeting room 1", en: "Meeting room 1" }', file_get_contents("$dir/rooms.yaml"));
        $this->assertStringNotContainsString('{ en:', file_get_contents("$dir/departments.yaml"));
        $this->artisan('pack:install', ['path' => $dir, '--validate-only' => true])->assertSuccessful();
    }

    public function test_a_name_with_a_comma_or_a_quote_survives(): void
    {
        $this->make(['--name' => 'Smith, "Jones" & Co', '--admin-name' => 'Zoë "ZZ" O\'Neil, Jr.'])->assertSuccessful();

        $dir = base_path('packs/'.self::SLUG);
        $this->artisan('pack:install', ['path' => $dir])->assertSuccessful();
        $this->assertSame('Smith, "Jones" & Co', setting('company.name'));
        $this->assertSame('Zoë "ZZ" O\'Neil, Jr.', User::where('email', 'anna@acme.test')->value('name'));
    }

    public function test_it_will_not_overwrite_a_pack_unless_told_to(): void
    {
        $this->make()->assertSuccessful();
        file_put_contents(base_path('packs/'.self::SLUG.'/people.csv'), "name,email,roles,departments,job_title,password\nMy edit,me@acme.test,admin,,,\n");

        $this->make()->expectsOutputToContain('already exists')->assertFailed();
        $this->assertStringContainsString('My edit', file_get_contents(base_path('packs/'.self::SLUG.'/people.csv')));

        $this->make(['--force' => true])->assertSuccessful();
        $this->assertStringNotContainsString('My edit', file_get_contents(base_path('packs/'.self::SLUG.'/people.csv')));
    }

    public function test_it_refuses_names_and_settings_that_would_cause_trouble(): void
    {
        $this->artisan('pack:new', ['slug' => 'demo'])->assertFailed();
        $this->artisan('pack:new', ['slug' => '_skeleton'])->assertFailed();
        $this->artisan('pack:new', ['slug' => '../escape'])->assertFailed();
        $this->artisan('pack:new', ['slug' => 'Has Spaces'])->assertFailed();
        $this->make(['--locales' => 'fr'])->expectsOutputToContain('Languages must be some of')->assertFailed();
        $this->make(['--locales' => 'en', '--default-locale' => 'el'])->assertFailed();
        $this->make(['--timezone' => 'Mars/Olympus'])->expectsOutputToContain('Unknown time zone')->assertFailed();
        $this->make(['--admin-email' => 'not-an-email'])->assertFailed();
        $this->assertDirectoryDoesNotExist(base_path('packs/'.self::SLUG));
        $this->assertFileExists(base_path('packs/demo/pack.yaml'), 'the demo is untouched');
    }

    public function test_the_skeleton_itself_stays_a_valid_pack(): void
    {
        $this->artisan('pack:install', ['path' => base_path('packs/_skeleton'), '--validate-only' => true])->assertSuccessful();
    }
}
