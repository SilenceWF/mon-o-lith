<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Support\PublicDemo;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** HUB_DEMO_PUBLIC: every visitor has a company of their own, and nobody can reach anything outside it. */
class PublicDemoTest extends TestCase
{
    private static string $dir;

    /** @var array<string, array<string, string>> the cookies each visitor's browser holds */
    private array $jars = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$dir = sys_get_temp_dir().'/hub-demo-'.Str::random(8);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->fresh();
        foreach (glob(self::$dir.'/*', GLOB_ONLYDIR) ?: [] as $copy) {
            File::deleteDirectory($copy);
        }
    }

    public static function tearDownAfterClass(): void
    {
        (new Filesystem)->deleteDirectory(self::$dir);
        parent::tearDownAfterClass();
    }

    /** Every request of a real server starts with a clean application. */
    private function fresh(array $settings = []): void
    {
        $this->refreshApplication();
        config(['portal.demo.public' => true, 'portal.demo.dir' => self::$dir, 'portal.demo.per_hour' => 1000, 'cache.stores.file.path' => self::$dir.'/.cache', ...$settings]);
    }

    private function as(string $visitor, string $method, string $uri, array $data = [], array $headers = ['Accept' => 'text/html'], array $settings = []): TestResponse
    {
        $this->fresh($settings);
        $response = $this->call($method, $uri, $data, $this->jars[$visitor] ?? [], server: $this->transformHeadersToServerVars($headers));
        foreach ($response->headers->getCookies() as $cookie) {
            $this->jars[$visitor][$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }

    private function arrive(string $visitor): void
    {
        $response = $this->as($visitor, 'GET', '/');
        if ($response->isRedirect()) { // the first visitor of the day waits for the model
            $response = $this->as($visitor, 'GET', '/');
        }
        $response->assertOk()->assertSee('your own copy of a made-up company')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    private function copies(): int
    {
        return count(glob(self::$dir.'/*', GLOB_ONLYDIR) ?: []);
    }

    public function test_two_visitors_do_not_see_what_the_other_one_does(): void
    {
        $this->arrive('anna');
        $this->arrive('ben');
        $this->assertNotSame($this->jars['anna'][PublicDemo::COOKIE], $this->jars['ben'][PublicDemo::COOKIE]);
        $this->assertSame(2, $this->copies());

        foreach (['anna', 'ben'] as $visitor) {
            $this->as($visitor, 'POST', '/demo/become', ['who' => 'admin'])->assertRedirect('/');
        }
        $this->as('anna', 'GET', '/admin/departments')->assertOk();
        Department::create(['key' => 'annas', 'name' => ['en' => 'Anna was here', 'el' => 'Anna was here'], 'color' => '#112233']);

        $this->as('anna', 'GET', '/admin/departments')->assertOk()->assertSee('Anna was here');
        $this->as('ben', 'GET', '/admin/departments')->assertOk()->assertDontSee('Anna was here');
        $this->arrive('cleo');
        $this->assertFalse(Department::where('key', 'annas')->exists(), 'a new visitor starts clean');
    }

    public function test_a_visitor_can_be_each_of_the_people_and_a_guest_again(): void
    {
        $this->arrive('anna');
        foreach (PublicDemo::PEOPLE as $person) {
            $this->as('anna', 'POST', '/demo/become', ['who' => $person])->assertRedirect('/');
            $this->as('anna', 'GET', '/')->assertOk();
            $this->assertSame($person.'@helios-foods.example', auth()->user()?->email);
        }
        $this->as('anna', 'POST', '/demo/become', ['who' => 'guest'])->assertRedirect('/');
        $this->as('anna', 'GET', '/')->assertOk();
        $this->assertNull(auth()->user());
        $this->as('anna', 'POST', '/demo/become', ['who' => 'root'])->assertSessionHasErrors('who');
    }

    public function test_starting_again_deletes_the_copy(): void
    {
        $this->arrive('anna');
        $first = $this->jars['anna'][PublicDemo::COOKIE];
        $this->as('anna', 'POST', '/demo/restart')->assertRedirect('/');
        $this->assertDirectoryDoesNotExist(self::$dir.'/'.$first);
        $this->arrive('anna');
        $this->assertNotSame($first, $this->jars['anna'][PublicDemo::COOKIE]);
    }

    public function test_uploads_backups_push_and_microsoft_are_closed(): void
    {
        $this->arrive('anna');
        $this->as('anna', 'POST', '/demo/become', ['who' => 'admin']);
        $this->as('anna', 'GET', '/admin/backups')->assertForbidden()->assertSee('Not in the demo');
        $this->as('anna', 'GET', '/admin/backups/hub.zip')->assertForbidden();
        $this->as('anna', 'GET', '/setup')->assertForbidden();
        $this->as('anna', 'GET', '/auth/microsoft')->assertForbidden();
        $upload = collect(app('router')->getRoutes())->first(fn ($route) => str_ends_with($route->uri(), '/upload-file'))->uri();
        foreach (['/boards/1/images', '/'.$upload, '/push/subscribe', '/setup'] as $uri) {
            $this->as('anna', 'POST', $uri)->assertForbidden();
        }
        $this->as('anna', 'GET', '/admin/settings')->assertOk();
        $this->assertSame('array', config('mail.default'), 'nothing is ever sent');
        $this->assertFalse((bool) config('portal.push.enabled'));
    }

    public function test_robots_and_pictures_get_no_copy_and_a_lost_copy_is_not_an_error(): void
    {
        $this->arrive('anna');
        $this->as('robot', 'GET', '/', headers: ['Accept' => '*/*'])->assertOk()->assertCookieMissing(PublicDemo::COOKIE);
        $this->as('robot', 'GET', '/brand/logo', headers: ['Accept' => 'image/*'])->assertOk();
        $this->assertSame(1, $this->copies());

        File::deleteDirectory(self::$dir.'/'.$this->jars['anna'][PublicDemo::COOKIE]);
        $this->as('anna', 'POST', '/demo/become', ['who' => 'admin'])->assertRedirect('/');
        $this->as('anna', 'POST', '/demo/become', ['who' => 'admin'], ['Accept' => 'application/json'])->assertStatus(419);
        $this->arrive('anna');
    }

    public function test_the_cookie_cannot_name_another_folder(): void
    {
        $this->arrive('anna');
        foreach (['../.model', '.model', '../../', str_repeat('a', 40), $this->jars['anna'][PublicDemo::COOKIE].'/..'] as $name) {
            $this->jars['eve'] = [PublicDemo::COOKIE => $name];
            $this->arrive('eve');
            $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{40}$/', $this->jars['eve'][PublicDemo::COOKIE]);
            $this->assertNotSame($name, $this->jars['eve'][PublicDemo::COOKIE]);
        }
    }

    public function test_copies_are_limited_and_swept(): void
    {
        $this->arrive('anna');
        $this->as('ben', 'GET', '/', settings: ['portal.demo.max' => 1])->assertStatus(429)->assertSee('The demo is busy');
        $this->assertSame(1, $this->copies());
        $this->as('anna', 'GET', '/', settings: ['portal.demo.max' => 1])->assertOk();

        touch(self::$dir.'/'.$this->jars['anna'][PublicDemo::COOKIE].'/used', time() - 3 * 3600);
        $this->as('ben', 'GET', '/', settings: ['portal.demo.max' => 1])->assertOk();
        $this->assertDirectoryDoesNotExist(self::$dir.'/'.$this->jars['anna'][PublicDemo::COOKIE]);

        $this->as('cleo', 'GET', '/', settings: ['portal.demo.per_hour' => 1, 'cache.stores.file.path' => self::$dir.'/.few'])->assertOk();
        $this->as('dan', 'GET', '/', settings: ['portal.demo.per_hour' => 1, 'cache.stores.file.path' => self::$dir.'/.few'])->assertStatus(429);
    }

    public function test_a_copy_that_fills_the_disk_is_not_opened_again(): void
    {
        $this->arrive('anna');
        $first = $this->jars['anna'][PublicDemo::COOKIE];
        $file = fopen(self::$dir.'/'.$first.'/database.sqlite', 'r+');
        ftruncate($file, 21 * 1024 * 1024);
        fclose($file);
        $this->arrive('anna');
        $this->assertNotSame($first, $this->jars['anna'][PublicDemo::COOKIE]);
    }

    public function test_the_model_is_built_again_every_day(): void
    {
        $this->arrive('anna');
        file_put_contents(self::$dir.'/.model/day', '2020-01-01 en');
        $this->as('ben', 'GET', '/rooms')->assertRedirect('/rooms');
        $this->as('ben', 'GET', '/rooms')->assertOk();
        $this->assertStringContainsString(now(config('app.timezone'))->toDateString(), (string) file_get_contents(self::$dir.'/.model/day'));
        $this->fresh();
        $this->artisan('hub:demo-model')->expectsOutputToContain('was ready already')->assertSuccessful();
    }

    public function test_without_the_switch_there_is_no_demo(): void
    {
        $this->fresh(['portal.demo.public' => false]);
        $this->artisan('migrate');
        $before = config('database.connections.sqlite.database');
        $this->post('/demo/become', ['who' => 'admin'])->assertRedirect('/setup'); // like every page of a Hub with no company
        $this->artisan('hub:demo')->assertSuccessful();
        $this->post('/demo/become', ['who' => 'admin'])->assertNotFound();
        $this->post('/demo/restart')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('made-up company')->assertHeaderMissing('X-Robots-Tag');
        $this->assertSame($before, config('database.connections.sqlite.database'));
        $this->artisan('hub:demo-model')->assertFailed();
        $this->assertNotNull(User::first());
        DB::purge('sqlite');
    }
}
