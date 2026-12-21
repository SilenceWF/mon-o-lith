<?php

namespace App\Services\Backup;

use App\Services\Audit;
use App\Services\Privacy\ErasureLedger;
use App\Support\Settings;
use App\Support\Version;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * A backup is one zip file:
 *
 *   manifest.json            what it is (version, date, database driver, the migrations, a checksum of every entry)
 *   database/<table>.ndjson  every table, one JSON object per line: the same format whatever the database (SQLite or MySQL)
 *   files/<area>/…           what people uploaded (storage/app/private, pack, public)
 *   pack/<slug>/…            the company pack folder, if it is on this server
 *   ledger/erasures.ndjson   who was erased (numbers only), so a restore does not bring them back
 *   env/.env                 only when asked for AND the archive is encrypted
 *
 * Sessions, caches and queues are left out. With a password the whole archive is encrypted (AES-256).
 */
class Backup
{
    public const FORMAT = 1;

    public const PREFIX = 'hub-backup-';

    public const SAFETY_PREFIX = 'hub-before-restore-';

    /** Tables that hold nothing worth keeping (people sign in again, caches refill). */
    public const SKIP_TABLES = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'migrations'];

    /** Folders of storage/app that belong in a backup; pwa (icons) is made again, pack-uploads is temporary. */
    public const FILE_AREAS = ['private', 'pack', 'public'];

    public function __construct(private Settings $settings, private ErasureLedger $ledger) {}

    public function dir(): string
    {
        return rtrim((string) config('portal.backup.dir'), '/\\');
    }

    public static function encryptionAvailable(): bool
    {
        return method_exists(ZipArchive::class, 'setEncryptionName') && defined('ZipArchive::EM_AES_256');
    }

    /**
     * @return array{path: string, name: string, size: int, encrypted: bool, tables: int, rows: int, files: int, copy: ?array{ok: bool, to: string, error: ?string}, pruned: int}
     *
     * @throws RuntimeException
     */
    public function create(string $by = 'command', ?string $password = null, bool $withEnv = false, string $prefix = self::PREFIX, bool $copy = true): array
    {
        $password ??= config('portal.backup.password') ?: null;
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is needed for backups.');
        }
        if ($password !== null && ! self::encryptionAvailable()) {
            throw new RuntimeException('This PHP cannot encrypt zip files; remove BACKUP_PASSWORD or update PHP/libzip.');
        }
        if ($withEnv && $password === null) {
            throw new RuntimeException('The .env file holds secrets: it is only included in an encrypted backup (set BACKUP_PASSWORD).');
        }
        $dir = $this->dir();
        File::ensureDirectoryExists($dir, 0775);
        $name = $prefix.now()->utc()->format('Ymd-His').($password !== null ? '-enc' : '').'.zip';
        $path = $dir.DIRECTORY_SEPARATOR.$name;
        $work = $dir.DIRECTORY_SEPARATOR.'.work-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($work, 0775);

        try {
            $result = $this->write($path, $work, $password, $withEnv);
        } catch (Throwable $e) {
            @unlink($path);
            $this->record(['ok' => false, 'at' => now()->utc()->toIso8601String(), 'error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        } finally {
            File::deleteDirectory($work);
        }

        // Read it back: a backup that cannot be read is worse than none.
        $check = $this->verify($path, $password);
        if ($check['problems'] !== []) {
            @unlink($path);
            $this->record(['ok' => false, 'at' => now()->utc()->toIso8601String(), 'error' => 'The new archive failed its own check: '.$check['problems'][0]]);
            throw new RuntimeException('The new archive failed its own check: '.$check['problems'][0]);
        }

        $copyResult = $copy ? $this->copyAway($path, $name) : null;
        $pruned = $prefix === self::PREFIX ? $this->prune() : $this->prune(self::SAFETY_PREFIX, 3);
        $summary = ['path' => $path, 'name' => $name, 'size' => (int) filesize($path), 'encrypted' => $password !== null] + $result + ['copy' => $copyResult, 'pruned' => $pruned];
        if ($prefix === self::PREFIX) {
            $this->record(['ok' => ($copyResult['ok'] ?? true), 'at' => now()->utc()->toIso8601String(), 'name' => $name, 'size' => $summary['size'], 'encrypted' => $summary['encrypted'],
                'copy' => $copyResult, 'error' => $copyResult && ! $copyResult['ok'] ? 'The second copy failed: '.$copyResult['error'] : null]);
        }
        if (Schema::hasTable('audit_logs')) {
            Audit::log('backup.created', null, ['by' => $by, 'size' => $summary['size'], 'encrypted' => $summary['encrypted'], 'tables' => $summary['tables']]);
        }

        return $summary;
    }

    /** @return array{tables: int, rows: int, files: int} */
    private function write(string $path, string $work, ?string $password, bool $withEnv): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot create $path (is the folder writable?).");
        }
        $entries = [];
        $add = function (string $entry, string $file) use ($zip, &$entries): void {
            $zip->addFile($file, $entry);
            $entries[$entry] = (string) hash_file('sha256', $file);
        };

        // The database, table by table.
        $tables = [];
        $rows = 0;
        foreach (Schema::getTableListing() as $table) {
            $table = preg_replace('/^.*\./', '', $table);
            if (in_array($table, self::SKIP_TABLES, true)) {
                continue;
            }
            $file = $work.DIRECTORY_SEPARATOR.$table.'.ndjson';
            $handle = fopen($file, 'wb');
            $count = 0;
            $query = DB::table($table);
            if (Schema::hasColumn($table, 'id')) {
                $query->orderBy('id');
            }
            foreach ($query->cursor() as $row) {
                $line = json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
                fwrite($handle, $line."\n");
                $count++;
            }
            fclose($handle);
            $add('database/'.$table.'.ndjson', $file);
            $tables[$table] = ['rows' => $count, 'columns' => Schema::getColumnListing($table)];
            $rows += $count;
        }

        // What people uploaded.
        $files = 0;
        foreach (self::FILE_AREAS as $area) {
            foreach ($this->filesIn(storage_path('app/'.$area)) as $relative => $real) {
                $add('files/'.$area.'/'.$relative, $real);
                $files++;
            }
        }
        // The company pack on this server (a copy of the demo is in the repository already).
        $slug = (string) $this->settings->get('pack.slug', '');
        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $slug) && ! in_array($slug, ['demo', '_skeleton'], true) && is_dir(base_path('packs/'.$slug))) {
            foreach ($this->filesIn(base_path('packs/'.$slug)) as $relative => $real) {
                $add('pack/'.$slug.'/'.$relative, $real);
                $files++;
            }
        }
        if (is_file($this->ledger->path())) {
            $add('ledger/erasures.ndjson', $this->ledger->path());
        }
        if ($withEnv && is_file(base_path('.env'))) {
            $add('env/.env', base_path('.env'));
        }

        $manifest = [
            'format' => self::FORMAT, 'app' => 'mon-o-lith', 'version' => Version::current(), 'created_at' => now()->utc()->toIso8601String(),
            'driver' => DB::connection()->getDriverName(), 'encrypted' => $password !== null, 'includes_env' => $withEnv && is_file(base_path('.env')),
            'key_fingerprint' => $this->keyFingerprint(), 'pack' => $slug, 'migrations' => $this->migrationNames(), 'tables' => $tables, 'entries' => $entries,
        ];
        $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        if ($password !== null) {
            $zip->setPassword($password);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $zip->setEncryptionIndex($i, ZipArchive::EM_AES_256);
            }
        }
        if (! $zip->close()) {
            throw new RuntimeException('Writing the archive failed (is the disk full?).');
        }

        return ['tables' => count($tables), 'rows' => $rows, 'files' => $files];
    }

    /** @return array<string, string> relative path => real path, files only, no links, no hidden work folders */
    private function filesIn(string $root): array
    {
        $out = [];
        if (! is_dir($root)) {
            return $out;
        }
        $root = rtrim(str_replace('\\', '/', (string) realpath($root)), '/');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink() || ! $file->isFile()) {
                continue;
            }
            $real = str_replace('\\', '/', $file->getPathname());
            $relative = ltrim(substr($real, strlen($root)), '/');
            if ($relative === '' || str_starts_with(basename($relative), '.git')) {
                continue;
            }
            $out[$relative] = $file->getPathname();
        }
        ksort($out);

        return $out;
    }

    /** @return string[] */
    public function migrationNames(): array
    {
        $migrator = app('migrator');
        $names = array_keys($migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths())));
        sort($names);

        return $names;
    }

    /** A short fingerprint of APP_KEY (not the key): a restore on a server with another key cannot read the encrypted settings. */
    public function keyFingerprint(): string
    {
        return substr(hash('sha256', 'mon-o-lith|'.config('app.key')), 0, 12);
    }

    /**
     * Opens an archive and checks every entry against the manifest.
     *
     * @return array{manifest: ?array, problems: string[], encrypted: bool}
     */
    public function verify(string $path, ?string $password = null): array
    {
        $problems = [];
        $zip = new ZipArchive;
        if (! is_file($path) || $zip->open($path) !== true) {
            return ['manifest' => null, 'problems' => ['The file is not a readable zip archive.'], 'encrypted' => false];
        }
        if ($password !== null) {
            $zip->setPassword($password);
        }
        $raw = $zip->getFromName('manifest.json');
        if ($raw === false) {
            $encrypted = $zip->locateName('manifest.json') !== false && $password === null;
            $zip->close();

            return ['manifest' => null, 'problems' => [$encrypted ? 'The archive is encrypted: a password is needed (and it must be the right one).' : 'This is not a mon-o-lith backup (no manifest.json), or the password is wrong.'], 'encrypted' => true];
        }
        $manifest = json_decode($raw, true);
        if (! is_array($manifest) || ($manifest['app'] ?? null) !== 'mon-o-lith' || ($manifest['format'] ?? null) !== self::FORMAT) {
            $zip->close();

            return ['manifest' => null, 'problems' => ['This is not a backup this version understands (format '.json_encode($manifest['format'] ?? null).').'], 'encrypted' => (bool) ($manifest['encrypted'] ?? false)];
        }
        foreach ((array) ($manifest['entries'] ?? []) as $entry => $sha) {
            $stream = $zip->getStream($entry);
            if ($stream === false) {
                $problems[] = "Missing in the archive: $entry";

                continue;
            }
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);
            fclose($stream);
            if (! hash_equals((string) $sha, hash_final($hash))) {
                $problems[] = "Damaged (checksum differs): $entry";
            }
        }
        $zip->close();

        return ['manifest' => $manifest, 'problems' => $problems, 'encrypted' => (bool) ($manifest['encrypted'] ?? false)];
    }

    /** The backups in the folder, newest first. @return array<int, array{name: string, path: string, size: int, at: int, encrypted: bool, safety: bool}> */
    public function list(): array
    {
        $files = glob($this->dir().DIRECTORY_SEPARATOR.'hub-*.zip') ?: [];
        $rows = array_map(fn ($f) => [
            'name' => basename($f), 'path' => $f, 'size' => (int) filesize($f), 'at' => (int) filemtime($f),
            'encrypted' => str_ends_with(basename($f), '-enc.zip'), 'safety' => str_starts_with(basename($f), self::SAFETY_PREFIX),
        ], $files);
        usort($rows, fn ($a, $b) => $b['at'] <=> $a['at'] ?: strcmp($b['name'], $a['name']));

        return $rows;
    }

    /** Is this the name of one of our files? (Used before a download.) */
    public static function validName(string $name): bool
    {
        return preg_match('/^hub-(backup|before-restore)-\d{8}-\d{6}(-enc)?\.zip$/', $name) === 1;
    }

    /** Delete the oldest beyond the number to keep. @return int how many */
    public function prune(string $prefix = self::PREFIX, ?int $keep = null): int
    {
        $keep = max(1, $keep ?? (int) config('portal.backup.keep', 14));
        $mine = array_values(array_filter($this->list(), fn ($f) => str_starts_with($f['name'], $prefix)));
        $gone = 0;
        foreach (array_slice($mine, $keep) as $old) {
            if (@unlink($old['path'])) {
                $gone++;
            }
        }

        return $gone;
    }

    /** @return array{ok: bool, to: string, error: ?string}|null */
    private function copyAway(string $path, string $name): ?array
    {
        $to = rtrim((string) config('portal.backup.copy_to'), '/\\');
        if ($to === '') {
            return null;
        }
        try {
            File::ensureDirectoryExists($to, 0775);
            if (! @copy($path, $to.DIRECTORY_SEPARATOR.$name)) {
                throw new RuntimeException('could not write there');
            }
            // The same number of copies as here.
            $copies = glob($to.DIRECTORY_SEPARATOR.self::PREFIX.'*.zip') ?: [];
            rsort($copies);
            foreach (array_slice($copies, max(1, (int) config('portal.backup.keep', 14))) as $old) {
                @unlink($old);
            }

            return ['ok' => true, 'to' => $to, 'error' => null];
        } catch (Throwable $e) {
            return ['ok' => false, 'to' => $to, 'error' => $e->getMessage()];
        }
    }

    /** Is there anything in this database worth a safety copy? (A server that was never set up has not.) */
    public function hasData(): bool
    {
        return Schema::hasTable('users') && Schema::hasTable('migrations') && DB::table('users')->exists();
    }

    /** What the last run said (kept in the settings). @return ?array{ok: bool, at: string, name?: string, size?: int, encrypted?: bool, error?: ?string} */
    public function last(): ?array
    {
        if (! Schema::hasTable('settings')) {
            return null;
        }
        $last = $this->settings->get('backup.last');

        return is_array($last) ? $last : null;
    }

    private function record(array $info): void
    {
        if (Schema::hasTable('settings')) {
            $this->settings->set('backup', ['last' => $info]);
        }
    }

    /** Whole days since the last good backup, or null when there never was one. */
    public function ageDays(): ?float
    {
        $newest = null;
        foreach ($this->list() as $f) {
            if (! $f['safety']) {
                $newest = $f['at'];
                break;
            }
        }
        $last = $this->last();
        $at = max((int) $newest, ($last['ok'] ?? false) && ! empty($last['at']) ? (int) strtotime($last['at']) : 0);

        return $at > 0 ? round((now()->timestamp - $at) / 86400, 2) : null;
    }
}
