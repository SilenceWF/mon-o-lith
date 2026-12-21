<?php

namespace Tests\Feature;

use App\Support\Doctor;
use App\Support\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** `php artisan hub:doctor`: the installation check for whoever sets the Hub up. */
class DoctorTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    private function row(string $key): ?array
    {
        return collect(app(Doctor::class)->run())->firstWhere('key', $key);
    }

    public function test_the_version_is_the_newest_numbered_heading_of_the_changelog(): void
    {
        preg_match('/^## (\d+\.\d+\.\d+)\b/m', (string) file_get_contents(base_path('CHANGELOG.md')), $m);
        $this->assertSame($m[1], Version::current());
        $this->assertStringContainsString('mon-o-lith '.$m[1], $this->row('version')['label']);
    }

    public function test_a_healthy_start_passes_the_checks_that_do_not_depend_on_the_company(): void
    {
        foreach (['env', 'key', 'folders', 'database', 'migrations'] as $key) {
            $this->assertSame(Doctor::OK, $this->row($key)['status'], $key);
        }
        $this->assertSame(Doctor::WARN, $this->row('pack')['status'], 'an empty Hub is a warning, not a failure');
        $this->assertNotNull($this->row('sys.push'), 'it includes what the Settings page shows');
    }

    public function test_it_says_what_is_wrong_and_how_to_fix_it(): void
    {
        config(['app.key' => '']);
        $this->assertSame([Doctor::FAIL, 'php artisan key:generate'], [$this->row('key')['status'], $this->row('key')['fix']]);

        DB::table('migrations')->where('migration', 'like', '%add_invitations_to_visitors')->delete();
        $row = $this->row('migrations');
        $this->assertSame(Doctor::FAIL, $row['status']);
        $this->assertStringContainsString('1 migration', $row['detail']);
        $this->assertSame('php artisan migrate --force', $row['fix']);
    }

    public function test_the_demo_pack_is_not_acceptable_where_people_could_sign_in_with_its_password(): void
    {
        $this->installDemo();
        config(['portal.local_auth' => true]);
        $this->assertSame(Doctor::FAIL, $this->row('demo')['status']);

        config(['portal.local_auth' => false]);
        $this->assertNull($this->row('demo'));
        $this->assertSame(Doctor::OK, $this->row('pack')['status']);
    }

    public function test_production_asks_for_rotating_logs_and_switching_password_sign_in_off_once_entra_works(): void
    {
        $this->app['env'] = 'production';
        config(['logging.default' => 'stack', 'portal.local_auth' => true, 'services.microsoft.client_id' => 'abc']);

        $this->assertSame(Doctor::WARN, $this->row('log')['status']);
        $this->assertSame(Doctor::WARN, $this->row('local_auth')['status']);

        config(['logging.default' => 'daily', 'portal.local_auth' => false]);
        $this->assertSame(Doctor::OK, $this->row('log')['status']);
        $this->assertNull($this->row('local_auth'));
    }

    public function test_the_command_prints_the_result_and_its_exit_code_follows_the_failures(): void
    {
        $rows = app(Doctor::class)->run();
        $fails = Doctor::count($rows, Doctor::FAIL);
        $warns = Doctor::count($rows, Doctor::WARN);
        $this->assertGreaterThan(0, $warns);

        $this->artisan('hub:doctor')->expectsOutputToContain('Application key')->assertExitCode($fails > 0 ? 1 : 0);
        $this->artisan('hub:doctor', ['--strict' => true])->assertExitCode(1);
    }

    public function test_the_json_form_is_for_monitoring(): void
    {
        config(['app.key' => '']);
        $this->artisan('hub:doctor', ['--json' => true])->expectsOutputToContain('"ok": false')->expectsOutputToContain('"key": "key"')->assertExitCode(1);
    }

    public function test_the_health_address_works_before_a_pack_is_installed_and_reports_the_version(): void
    {
        config(['portal.health.token' => 'secret']); // a fresh Hub, nothing installed yet: monitoring must still get an answer
        $this->withToken('secret')->getJson('/health')->assertJsonPath('version', Version::current());
    }
}
