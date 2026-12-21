<?php

namespace App\Services\Backup;

use App\Models\User;
use App\Models\Visitor;
use App\Services\Audit;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\ErasureLedger;
use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Puts a backup (see Backup) back. It replaces ALL data of this Hub: it checks the archive first, takes a backup of what is here
 * now, rebuilds the tables with the migrations of this version, loads the rows, replaces the uploaded files and the pack folder,
 * and then repeats the erasures that happened after the backup was made (see ErasureLedger) and the retention rules, so that
 * people who were deleted do not come back.
 *
 * The backup has to come from the same version of the Hub (the same migrations): restore it on that version, then update.
 */
class Restore
{
    /** The safety backup made by the latest run (null: none was needed). */
    public ?string $safety = null;

    public function __construct(private Backup $backup, private ErasureLedger $ledger, private Settings $settings) {}

    /**
     * Everything that can be checked without changing anything.
     *
     * @return array{manifest: ?array, problems: string[], warnings: string[]}
     */
    public function inspect(string $path, ?string $password): array
    {
        $check = $this->backup->verify($path, $password);
        $problems = $check['problems'];
        $warnings = [];
        $manifest = $check['manifest'];
        if ($manifest !== null && $problems === []) {
            $archived = (array) ($manifest['migrations'] ?? []);
            $current = $this->backup->migrationNames();
            if ($archived !== $current) {
                $newer = array_values(array_diff($archived, $current));
                $older = array_values(array_diff($current, $archived));
                $problems[] = $newer !== []
                    ? 'This backup is from a newer version ('.($manifest['version'] ?? '?').'): update the Hub first, then restore. It knows '.$newer[0].' and more.'
                    : 'This backup is from an older version ('.($manifest['version'] ?? '?').'; this Hub has '.count($older).' newer migration(s)). Restore it on that version (git checkout v'.($manifest['version'] ?? '?').'), then update.';
            }
            if (($manifest['key_fingerprint'] ?? '') !== $this->backup->keyFingerprint()) {
                $warnings[] = 'APP_KEY here is not the one the backup was made with: encrypted settings (mail or push secrets) cannot be read. Use the .env of the old server (it is in the backup if it was made with --with-env).';
            }
            if (($manifest['driver'] ?? '') !== DB::connection()->getDriverName()) {
                $warnings[] = 'The backup comes from '.($manifest['driver'] ?? '?').' and this Hub uses '.DB::connection()->getDriverName().': the data is moved over.';
            }
        }

        return ['manifest' => $manifest, 'problems' => $problems, 'warnings' => $warnings];
    }

    /**
     * @return array{tables: int, rows: int, files: int, replayed: int, audit_intact: bool, safety: ?string, env: ?string, warnings: string[], manifest: array}
     *
     * @throws RuntimeException
     */
    public function run(string $path, ?string $password, bool $safety = true): array
    {
        $check = $this->inspect($path, $password);
        if ($check['problems'] !== []) {
            throw new RuntimeException(implode("\n", $check['problems']));
        }
        $manifest = $check['manifest'];

        $safetyName = null;
        $this->safety = null;
        if ($safety && $this->backup->hasData()) {
            $safetyName = $this->safety = $this->backup->create('restore', null, false, Backup::SAFETY_PREFIX, false)['name'];
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Cannot open the archive.');
        }
        if ($password !== null) {
            $zip->setPassword($password);
        }

        $wasDown = app()->isDownForMaintenance();
        if (! $wasDown) {
            Artisan::call('down', ['--retry' => 60]);
        }
        try {
            $this->rebuildSchema();
            [$tables, $rows] = $this->loadRows($zip, $manifest);
            $files = $this->restoreFiles($zip, $manifest);
            $env = $this->extractEnv($zip);
            $ledger = $zip->getFromName('ledger/erasures.ndjson');
            $this->ledger->merge($ledger === false ? '' : $ledger);
            $zip->close();

            $this->settings->flush();
            Cache::flush();
            $replayed = $this->replayErasures();
            foreach (['privacy:prune', 'visitors:purge', 'presence:purge', 'privacy:anonymise-leavers'] as $job) {
                Artisan::call($job);
            }
            $this->settings->flush();
            Cache::flush();

            $intact = Audit::firstBrokenLink() === null;
            Audit::log('backup.restored', null, ['from' => $manifest['created_at'] ?? null, 'version' => $manifest['version'] ?? null, 'replayed' => $replayed, 'tables' => $tables, 'rows' => $rows]);
        } finally {
            if (! $wasDown) {
                Artisan::call('up');
            }
        }

        return ['tables' => $tables, 'rows' => $rows, 'files' => $files, 'replayed' => $replayed, 'audit_intact' => $intact, 'safety' => $safetyName, 'env' => $env, 'warnings' => $check['warnings'], 'manifest' => $manifest];
    }

    /** Empty database, then the tables of this version (and the system roles the migrations create). */
    private function rebuildSchema(): void
    {
        Schema::dropAllTables();
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if ($database !== ':memory:' && ! str_contains($database, 'mode=memory')) {
            DB::reconnect();
        }
        $code = Artisan::call('migrate', ['--force' => true]);
        if ($code !== 0) {
            throw new RuntimeException('Rebuilding the tables failed: '.trim(Artisan::output()));
        }
    }

    /** @return array{0: int, 1: int} tables, rows */
    private function loadRows(ZipArchive $zip, array $manifest): array
    {
        $tables = 0;
        $rows = 0;
        Schema::disableForeignKeyConstraints(); // outside the transaction: SQLite ignores it inside one
        try {
            DB::transaction(function () use ($zip, $manifest, &$tables, &$rows) {
                foreach (array_keys((array) $manifest['tables']) as $table) {
                    if (! Schema::hasTable($table)) {
                        throw new RuntimeException("The table $table in the backup does not exist here.");
                    }
                    if ($table === 'audit_logs' && DB::table('audit_logs')->exists()) {
                        throw new RuntimeException('The audit trail was not empty after rebuilding; stopping so nothing is lost.');
                    }
                    if ($table !== 'audit_logs') {
                        DB::table($table)->delete();
                    }
                    $columns = Schema::getColumnListing($table);
                    $stream = $zip->getStream('database/'.$table.'.ndjson');
                    if ($stream === false) {
                        throw new RuntimeException("database/$table.ndjson is missing from the archive.");
                    }
                    $size = max(1, intdiv(900, max(1, count($columns))));
                    $batch = [];
                    while (($line = fgets($stream)) !== false) {
                        $row = json_decode(trim($line), true);
                        if (! is_array($row)) {
                            continue;
                        }
                        $batch[] = array_intersect_key($row, array_flip($columns));
                        if (count($batch) >= $size) {
                            DB::table($table)->insert($batch);
                            $rows += count($batch);
                            $batch = [];
                        }
                    }
                    fclose($stream);
                    if ($batch !== []) {
                        DB::table($table)->insert($batch);
                        $rows += count($batch);
                    }
                    $tables++;
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return [$tables, $rows];
    }

    private function restoreFiles(ZipArchive $zip, array $manifest): int
    {
        $count = 0;
        foreach (Backup::FILE_AREAS as $area) {
            File::deleteDirectory(storage_path('app/'.$area));
            File::ensureDirectoryExists(storage_path('app/'.$area), 0775);
        }
        $slug = (string) ($manifest['pack'] ?? '');
        $packTarget = preg_match('/^[a-z0-9][a-z0-9_-]*$/', $slug) && ! in_array($slug, ['demo', '_skeleton'], true) ? base_path('packs/'.$slug) : null;
        $packCleared = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_starts_with($name, 'files/')) {
                $rest = substr($name, 6);
                $area = strtok($rest, '/');
                $relative = $this->safeRelative((string) substr($rest, strlen((string) $area) + 1));
                if (! in_array($area, Backup::FILE_AREAS, true) || $relative === null) {
                    continue;
                }
                $this->extract($zip, $name, storage_path('app/'.$area.'/'.$relative));
                $count++;
            } elseif ($packTarget !== null && str_starts_with($name, 'pack/'.$slug.'/')) {
                $relative = $this->safeRelative(substr($name, strlen('pack/'.$slug.'/')));
                if ($relative === null) {
                    continue;
                }
                if (! $packCleared) {
                    File::deleteDirectory($packTarget);
                    $packCleared = true;
                }
                $this->extract($zip, $name, $packTarget.'/'.$relative);
                $count++;
            }
        }

        return $count;
    }

    /** The .env of the old server is never put in place: it is saved next to the backups, for the administrator to use. */
    private function extractEnv(ZipArchive $zip): ?string
    {
        if ($zip->locateName('env/.env') === false) {
            return null;
        }
        $target = $this->backup->dir().DIRECTORY_SEPARATOR.'restored.env';
        $this->extract($zip, 'env/.env', $target);
        @chmod($target, 0600);

        return $target;
    }

    /** Erasures that happened after the backup was made happen again. */
    private function replayErasures(): int
    {
        $done = 0;
        $anonymiser = app(Anonymiser::class);
        foreach ($this->ledger->entries() as $entry) {
            try {
                if ($entry['type'] === ErasureLedger::USER) {
                    $user = User::find($entry['id']);
                    if ($user && ! $user->isAnonymised()) {
                        $anonymiser->anonymise($user, null, replay: true);
                        $done++;
                    }
                } elseif (Visitor::whereKey($entry['id'])->delete() > 0) {
                    $done++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $done;
    }

    /** A path from an archive that stays inside the folder it is put in. */
    private function safeRelative(string $path): ?string
    {
        $path = str_replace('\\', '/', $path);
        if ($path === '' || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('~(^|/)\.\.(/|$)~', $path) || preg_match('~^[A-Za-z]:~', $path) || str_ends_with($path, '/')) {
            return null;
        }

        return $path;
    }

    private function extract(ZipArchive $zip, string $entry, string $target): void
    {
        File::ensureDirectoryExists(dirname($target), 0775);
        $in = $zip->getStream($entry);
        if ($in === false) {
            throw new RuntimeException("Cannot read $entry from the archive.");
        }
        $out = fopen($target, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
    }
}
