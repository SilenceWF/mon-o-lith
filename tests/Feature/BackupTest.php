<?php

namespace Tests\Feature;

use App\Livewire\Admin\Backups as BackupsPage;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Audit;
use App\Services\Backup\Backup;
use App\Services\Backup\Restore;
use App\Services\Health\SchedulerHealth;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\ErasureLedger;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use App\Support\Settings;
use App\Support\SystemCheck;
use App\Support\Version;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Backup and restore against a real SQLite file (a restore drops and rebuilds tables, which an in-memory test transaction
 * cannot do), with storage moved to a temporary folder so no real upload is ever touched.
 */
class BackupTest extends TestCase
{
    private string $tmp;

    private const PACK = 'zz-backup-test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/hub-backup-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->tmp.'/storage/app/private/boards', 0775);
        File::ensureDirectoryExists($this->tmp.'/backups', 0775);
        $this->app->useStoragePath($this->tmp.'/storage');
        config(['portal.backup.dir' => $this->tmp.'/backups', 'portal.backup.password' => null, 'portal.backup.copy_to' => null, 'portal.backup.keep' => 14]);
        $this->useDatabase($this->tmp.'/main.sqlite');
        Artisan::call('migrate', ['--force' => true]);
        $this->installDemo();
        File::put($this->tmp.'/storage/app/private/boards/picture.png', 'PNG-bytes-1');
        File::deleteDirectory(base_path('packs/'.self::PACK));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        File::deleteDirectory(base_path('packs/'.self::PACK));
        parent::tearDown();
    }

    private function useDatabase(string $file): void
    {
        touch($file);
        config(['database.connections.sqlite.database' => $file]);
        DB::purge('sqlite');
        app(Settings::class)->flush();
    }

    private function backup(): Backup
    {
        return app(Backup::class);
    }

    private function host(): User
    {
        return User::where('email', 'employee@helios-foods.example')->firstOrFail();
    }

    private function zipOf(string $path, ?string $password = null): ZipArchive
    {
        $zip = new ZipArchive;
        $zip->open($path);
        if ($password) {
            $zip->setPassword($password);
        }

        return $zip;
    }

    // ── The archive ───────────────────────────────────────────────────────────────────

    public function test_a_backup_is_one_zip_with_the_tables_the_files_and_a_checksum_of_everything(): void
    {
        $result = $this->backup()->create();

        $this->assertFileExists($result['path']);
        $this->assertMatchesRegularExpression('/^hub-backup-\d{8}-\d{6}\.zip$/', $result['name']);
        $zip = $this->zipOf($result['path']);
        foreach (['manifest.json', 'database/users.ndjson', 'database/audit_logs.ndjson', 'database/settings.ndjson', 'files/private/boards/picture.png'] as $entry) {
            $this->assertNotFalse($zip->locateName($entry), $entry);
        }
        foreach (['sessions', 'cache', 'jobs', 'migrations'] as $skipped) {
            $this->assertFalse($zip->locateName("database/$skipped.ndjson"), "$skipped is not worth keeping");
        }
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame(['mon-o-lith', 1, false], [$manifest['app'], $manifest['format'], $manifest['encrypted']]);
        $this->assertSame(Version::current(), $manifest['version']);
        $this->assertSame($this->backup()->migrationNames(), $manifest['migrations']);
        $this->assertSame(User::count(), $manifest['tables']['users']['rows']);
        $this->assertSame(hash('sha256', 'PNG-bytes-1'), $manifest['entries']['files/private/boards/picture.png']);
        $this->assertSame([], $this->backup()->verify($result['path'])['problems']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.created']);
        $this->assertTrue($this->backup()->last()['ok']);
    }

    public function test_a_password_encrypts_every_entry_and_only_that_password_opens_it(): void
    {
        $result = $this->backup()->create(password: 'correct horse battery');

        $this->assertStringEndsWith('-enc.zip', $result['name']);
        $this->assertTrue($result['encrypted']);
        $zip = $this->zipOf($result['path']);
        $this->assertFalse($zip->getFromName('database/users.ndjson'), 'unreadable without the password');
        $this->assertStringNotContainsString('employee@helios-foods.example', (string) file_get_contents($result['path']));

        $this->assertStringContainsString('password', $this->backup()->verify($result['path'])['problems'][0]);
        $this->assertNotSame([], $this->backup()->verify($result['path'], 'wrong')['problems']);
        $this->assertSame([], $this->backup()->verify($result['path'], 'correct horse battery')['problems']);
        $this->assertStringContainsString('employee@helios-foods.example', $this->zipOf($result['path'], 'correct horse battery')->getFromName('database/users.ndjson'));
    }

    public function test_the_env_file_only_goes_into_an_encrypted_backup(): void
    {
        try {
            $this->backup()->create(withEnv: true);
            $this->fail('secrets must not go into a plain archive');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('encrypted', $e->getMessage());
        }
        $this->assertSame([], glob($this->tmp.'/backups/*.zip'), 'nothing half-made is left');

        $result = $this->backup()->create(password: 'pw-for-test', withEnv: true);
        $this->assertNotFalse($this->zipOf($result['path'], 'pw-for-test')->locateName('env/.env'));
    }

    public function test_damage_and_foreign_files_are_noticed(): void
    {
        $result = $this->backup()->create();
        $zip = $this->zipOf($result['path']);
        $zip->addFromString('database/users.ndjson', '{"id":1}');
        $zip->close();
        $this->assertStringContainsString('Damaged', $this->backup()->verify($result['path'])['problems'][0]);

        File::put($this->tmp.'/backups/not-a-backup.zip', 'plain text');
        $this->assertSame(['The file is not a readable zip archive.'], $this->backup()->verify($this->tmp.'/backups/not-a-backup.zip')['problems']);
        $other = new ZipArchive;
        $other->open($this->tmp.'/backups/other.zip', ZipArchive::CREATE);
        $other->addFromString('manifest.json', '{"app":"something else"}');
        $other->close();
        $this->assertStringContainsString('not a backup this version understands', $this->backup()->verify($this->tmp.'/backups/other.zip')['problems'][0]);
    }

    public function test_only_the_newest_are_kept_here_and_in_the_second_copy(): void
    {
        config(['portal.backup.keep' => 3, 'portal.backup.copy_to' => $this->tmp.'/nas']);
        for ($i = 0; $i < 5; $i++) {
            $this->travel(1)->minutes();
            $this->backup()->create();
        }

        $this->assertCount(3, glob($this->tmp.'/backups/hub-backup-*.zip'));
        $this->assertCount(3, glob($this->tmp.'/nas/hub-backup-*.zip'));
        $this->assertSame(['ok' => true, 'to' => $this->tmp.'/nas', 'error' => null], $this->backup()->create()['copy']);
    }

    public function test_a_failed_second_copy_is_reported_but_the_backup_stays(): void
    {
        File::put($this->tmp.'/a-file', 'x');
        config(['portal.backup.copy_to' => $this->tmp.'/a-file/inside']); // cannot be a folder

        $this->artisan('hub:backup')->expectsOutputToContain('second copy')->assertExitCode(1);
        $this->assertCount(1, glob($this->tmp.'/backups/hub-backup-*.zip'));
        $this->assertFalse($this->backup()->last()['ok']);
    }

    // ── Restoring ─────────────────────────────────────────────────────────────────────

    public function test_a_restore_brings_back_exactly_the_state_of_the_backup(): void
    {
        $visitors = app(Visitors::class);
        $before = $visitors->register($this->host(), ['name' => 'Before Backup', 'expected_on' => Zone::now()->format('Y-m-d')]);
        $backup = $this->backup()->create(password: 'pw');
        $usersThen = User::count();
        $auditThen = AuditLog::count();

        // what happens afterwards
        $visitors->register($this->host(), ['name' => 'After Backup', 'expected_on' => Zone::now()->format('Y-m-d')]);
        $this->host()->update(['name' => 'Renamed After']);
        User::where('email', 'auditor@helios-foods.example')->delete();
        File::put($this->tmp.'/storage/app/private/boards/picture.png', 'CHANGED');
        File::put($this->tmp.'/storage/app/private/boards/new.png', 'NEW');

        $result = app(Restore::class)->run($backup['path'], 'pw');

        $this->assertSame([$usersThen, ['Before Backup']], [User::count(), Visitor::pluck('name')->all()]);
        $this->assertSame('Before Backup', Visitor::find($before->id)->name);
        $this->assertNotSame('Renamed After', $this->host()->name);
        $this->assertNotNull(User::where('email', 'auditor@helios-foods.example')->first());
        $this->assertSame('PNG-bytes-1', File::get($this->tmp.'/storage/app/private/boards/picture.png'));
        $this->assertFileDoesNotExist($this->tmp.'/storage/app/private/boards/new.png');
        // The archive holds the audit trail as it was when it was read (the entry saying "backup created" comes just after), plus the restore itself.
        $this->assertSame($auditThen, AuditLog::count());
        $this->assertSame('backup.restored', AuditLog::orderByDesc('id')->value('action'));
        $this->assertTrue($result['audit_intact']);
        $this->assertNull(Audit::firstBrokenLink());
        $this->assertNotNull($result['safety'], 'what was here before is kept');
        $this->assertFileExists($this->tmp.'/backups/'.$result['safety']);
        $this->assertFalse(app()->isDownForMaintenance(), 'the Hub is back up');
    }

    public function test_a_backup_can_be_restored_on_a_new_server_with_an_empty_database(): void
    {
        $backup = $this->backup()->create(password: 'pw', withEnv: true);
        $users = User::count();
        $rows = array_sum(array_column($this->zipManifest($backup['path'], 'pw')['tables'], 'rows'));

        $this->useDatabase($this->tmp.'/new-server.sqlite'); // nothing in it, not even tables
        File::deleteDirectory($this->tmp.'/storage/app/private');

        $this->artisan('hub:restore', ['file' => $backup['name'], '--password' => 'pw', '--force' => true])
            ->expectsOutputToContain('Restored '.count($this->zipManifest($backup['path'], 'pw')['tables']).' tables')->expectsOutputToContain('audit trail is intact')->expectsOutputToContain('restored.env')->assertSuccessful();

        $this->assertSame($users, User::count());
        $this->assertSame('PNG-bytes-1', File::get($this->tmp.'/storage/app/private/boards/picture.png'));
        $this->assertFileExists($this->tmp.'/backups/restored.env');
        $this->assertSame([], glob($this->tmp.'/backups/hub-before-restore-*.zip'), 'an empty database has nothing to protect');
        $this->assertSame($rows, array_sum(array_column($this->zipManifest($backup['path'], 'pw')['tables'], 'rows')));
        $this->artisan('audit:verify')->assertSuccessful();
    }

    public function test_erasures_made_after_the_backup_happen_again_after_a_restore(): void
    {
        $leaver = $this->makeUser(['employee'], ['name' => 'Leaving Larry', 'email' => 'larry@company.example', 'is_active' => false]);
        $visitor = app(Visitors::class)->register($this->host(), ['name' => 'Erase Me', 'expected_on' => Zone::now()->format('Y-m-d')]);
        $backup = $this->backup()->create();

        // after the backup: Larry is anonymised, the visitor asks to be forgotten
        app(Anonymiser::class)->anonymise($leaver->fresh());
        $visitor->delete();
        app(ErasureLedger::class)->record(ErasureLedger::VISITOR, $visitor->id);

        $result = app(Restore::class)->run($backup['path'], null);

        $this->assertTrue($leaver->fresh()->isAnonymised(), 'nobody comes back from erasure');
        $this->assertStringNotContainsString('larry@', $leaver->fresh()->email);
        $this->assertNull(Visitor::find($visitor->id));
        $this->assertSame(2, $result['replayed']);
    }

    public function test_an_archive_from_another_version_is_refused_before_anything_changes(): void
    {
        $backup = $this->backup()->create();
        $zip = $this->zipOf($backup['path']);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $manifest['migrations'][] = '9999_01_01_000000_from_the_future';
        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->close();
        $users = User::count();

        $check = app(Restore::class)->inspect($backup['path'], null);
        $this->assertStringContainsString('newer version', $check['problems'][0]);
        try {
            app(Restore::class)->run($backup['path'], null);
            $this->fail('must not restore');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('update the Hub first', $e->getMessage());
        }
        $this->assertSame($users, User::count());
        $this->assertSame([], glob($this->tmp.'/backups/hub-before-restore-*.zip'), 'refused before the safety copy even');
    }

    public function test_a_hostile_archive_cannot_write_outside_the_storage_folders(): void
    {
        $backup = $this->backup()->create();
        $zip = $this->zipOf($backup['path']);
        $zip->addFromString('files/private/../../evil.txt', 'EVIL');
        $zip->addFromString('files/private/../../../evil2.txt', 'EVIL');
        $zip->addFromString('files/private//etc/passwd', 'EVIL');
        $zip->addFromString('files/other/x.txt', 'EVIL');
        $zip->close();

        app(Restore::class)->run($backup['path'], null);

        foreach ([$this->tmp.'/storage/evil.txt', $this->tmp.'/evil.txt', $this->tmp.'/evil2.txt', $this->tmp.'/storage/app/other/x.txt', $this->tmp.'/storage/app/private/evil.txt'] as $path) {
            $this->assertFileDoesNotExist($path);
        }
    }

    public function test_the_company_pack_folder_is_part_of_the_backup_and_comes_back(): void
    {
        $this->artisan('pack:new', ['slug' => self::PACK, '--name' => 'Zed', '--admin-email' => 'zed@zed.test', '--admin-name' => 'Zed Admin'])->assertSuccessful();
        $this->artisan('pack:install', ['path' => base_path('packs/'.self::PACK)])->assertSuccessful();
        $backup = $this->backup()->create();
        $this->assertNotFalse($this->zipOf($backup['path'])->locateName('pack/'.self::PACK.'/pack.yaml'));

        File::deleteDirectory(base_path('packs/'.self::PACK));
        app(Restore::class)->run($backup['path'], null);

        $this->assertFileExists(base_path('packs/'.self::PACK.'/pack.yaml'));
        $this->assertDirectoryExists(base_path('packs/demo'), 'the demo pack of the repository is never touched');
    }

    public function test_the_commands_check_ask_and_refuse(): void
    {
        $backup = $this->backup()->create(password: 'pw');
        $users = User::count();

        $this->artisan('hub:restore', ['file' => $backup['name'], '--dry-run' => true, '--password' => 'pw'])
            ->expectsOutputToContain('complete and readable')->expectsOutputToContain('nothing was changed')->assertSuccessful();
        $this->artisan('hub:restore', ['file' => $backup['name'], '--dry-run' => true, '--password' => 'nope'])->assertFailed();
        $this->artisan('hub:restore', ['file' => 'does-not-exist.zip'])->expectsOutputToContain('No such file')->assertFailed();

        $this->app['env'] = 'production';
        $this->artisan('hub:restore', ['file' => $backup['name'], '--password' => 'pw'])->expectsOutputToContain('--force')->assertFailed();
        $this->assertSame($users, User::count());
    }

    private function zipManifest(string $path, ?string $password): array
    {
        return json_decode($this->zipOf($path, $password)->getFromName('manifest.json'), true);
    }

    // ── Around it ─────────────────────────────────────────────────────────────────────

    public function test_the_system_check_and_the_schedule_know_about_backups(): void
    {
        $row = fn () => collect(app(SystemCheck::class)->report())->firstWhere('key', 'backup');
        $this->assertFalse($row()['ok']);
        $this->assertStringContainsString('BACKUP_ENABLED', $row()['detail']);

        config(['portal.backup.password' => 'pw']);
        $this->backup()->create();
        $this->assertTrue($row()['ok']);
        $this->travel(5)->days();
        $this->assertStringContainsString('days old', $row()['detail']);

        $this->assertArrayHasKey('hub:backup', SchedulerHealth::TASKS);
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'hub:backup'));
        $this->assertNotNull($event);
        config(['portal.backup.enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));
        config(['portal.backup.enabled' => true]);
        $this->assertTrue($event->filtersPass($this->app));
    }

    public function test_the_admin_page_lists_makes_and_hands_out_backups_to_administrators_only(): void
    {
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $employee = $this->makeUser(['employee'], ['locale' => 'en']);

        Livewire::actingAs($admin)->test(BackupsPage::class)->assertSee('There is no backup yet')->assertSee('Set BACKUP_PASSWORD')
            ->call('runNow')->assertSee('Last backup')->assertDispatched('toast');
        $name = basename(glob($this->tmp.'/backups/hub-backup-*.zip')[0]);

        $this->actingAs($admin)->get('/admin/backups')->assertOk()->assertSee($name)->assertSee('hub:restore');
        $this->get('/admin/backups/'.$name)->assertOk()->assertDownload($name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.downloaded']);
        $this->get('/admin/backups/hub-backup-20200101-000000.zip')->assertNotFound();
        $this->get('/admin/backups/'.rawurlencode('../../.env'))->assertNotFound();
        $this->get('/admin/backups/passwd')->assertNotFound();

        $this->actingAs($employee)->get('/admin/backups')->assertForbidden();
        $this->get('/admin/backups/'.$name)->assertForbidden();
    }
}
