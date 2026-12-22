<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\AssetLoan;
use App\Models\Booking;
use App\Models\Onboarding;
use App\Models\Presence;
use App\Models\User;
use App\Models\Visitor;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** 0.1.10: "try it in a minute": the fictional company with a little life in it, and never on a Hub that is in use. */
class HubDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00', 'UTC')); // Monday 09:00 in Athens
    }

    public function test_it_sets_up_the_demo_company_on_an_empty_hub_and_opens_in_the_chosen_language(): void
    {
        $this->assertSame(0, Artisan::call('hub:demo', ['--locale' => 'en']));

        $this->assertSame('demo', setting('pack.slug'));
        $this->assertSame('en', setting('default_locale'));
        $this->assertTrue(User::where('email', 'admin@helios-foods.example')->exists());
        $this->assertStringContainsString('well-known password', Artisan::output());
        $this->assertSame(0, Booking::count(), 'no sample content unless asked');
    }

    public function test_the_sample_content_makes_every_page_worth_looking_at(): void
    {
        $this->assertSame(0, Artisan::call('hub:demo', ['--sample' => true]));

        $this->assertGreaterThanOrEqual(3, Booking::count());
        $this->assertSame(1, Visitor::where('name', 'Vera Visitor')->count());
        $this->assertGreaterThanOrEqual(3, Visitor::where('name', 'Carl Contractor')->count(), 'a pass of several days');
        $this->assertSame(1, Announcement::count());
        $this->assertSame(3, Presence::count());
        $this->assertSame(1, AssetLoan::count());
        $this->assertSame(1, Onboarding::count());
        $this->assertStringContainsString('Added sample content', Artisan::output());
    }

    public function test_running_it_again_adds_nothing_twice(): void
    {
        Artisan::call('hub:demo', ['--sample' => true]);
        $bookings = Booking::count();
        $users = User::count();

        $this->assertSame(0, Artisan::call('hub:demo', ['--sample' => true]));

        $this->assertSame($bookings, Booking::count());
        $this->assertSame($users, User::count());
        $this->assertSame(1, Announcement::count());
        $this->assertStringContainsString('already there', Artisan::output());
    }

    public function test_it_refuses_a_hub_that_belongs_to_a_company(): void
    {
        app(Settings::class)->set('pack', ['slug' => 'acme', 'version' => '1']);

        $this->assertSame(1, Artisan::call('hub:demo'));
        $this->assertStringContainsString("already belongs to a company ('acme')", Artisan::output());
        $this->assertFalse(User::where('email', 'admin@helios-foods.example')->exists(), 'no well-known passwords on a real Hub');
    }

    public function test_it_refuses_a_hub_that_already_has_people(): void
    {
        User::create(['name' => 'Real Person', 'email' => 'real@company.example', 'is_active' => true]);

        $this->assertSame(1, Artisan::call('hub:demo'));
        $this->assertStringContainsString('already has people', Artisan::output());
        $this->assertSame(1, User::count());
    }

    public function test_it_only_knows_two_languages(): void
    {
        $this->assertSame(1, Artisan::call('hub:demo', ['--locale' => 'fr']));
        $this->assertNull(setting('pack.slug'));
    }

    public function test_the_deployment_files_keep_their_promises(): void
    {
        $dockerfile = (string) file_get_contents(base_path('Dockerfile'));
        $stages = [];
        preg_match_all('/^FROM\s+\S+\s+AS\s+(\S+)/mi', $dockerfile, $stages);

        $this->assertContains('demo', $stages[1]);
        $this->assertSame('runtime', end($stages[1]), 'a plain `docker build .` must make the production image, never the demo with its known password');
        $demo = substr($dockerfile, (int) strpos($dockerfile, 'AS demo'), (int) strpos($dockerfile, 'AS runtime') - (int) strpos($dockerfile, 'AS demo'));
        $this->assertStringContainsString('CMD []', $demo, 'the base image\'s CMD php-fpm would otherwise be run by the demo entrypoint');
        foreach (['docker/entrypoint.sh', 'docker/demo-entrypoint.sh', 'scripts/build-release.sh'] as $script) {
            $this->assertFileExists(base_path($script));
            exec('bash -n '.escapeshellarg(base_path($script)).' 2>&1', $out, $code);
            $this->assertSame(0, $code, "$script: ".implode("\n", $out));
        }
        $ignore = (string) file_get_contents(base_path('.dockerignore'));
        $this->assertStringContainsString('!packs/demo', $ignore, 'the demo image needs the demo company');
        $this->assertStringContainsString('target: runtime', (string) file_get_contents(base_path('docker-compose.yml')));
    }
}
