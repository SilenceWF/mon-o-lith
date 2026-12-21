<?php

namespace App\Support;

use App\Services\Health\SchedulerHealth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A check of the whole installation, for `php artisan hub:doctor`: what a person setting the Hub up on a server needs to know
 * and cannot see from a browser (or when the browser only shows an error). It adds to what Administration → Settings already
 * shows (SystemCheck) the things that only the command line can see: the .env file, folders, built assets, pending migrations.
 */
class Doctor
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    /** @var array<int, array{key: string, status: string, label: string, detail: string, fix: string}> */
    private array $rows = [];

    /** @return array<int, array{key: string, status: string, label: string, detail: string, fix: string}> */
    public function run(): array
    {
        $this->rows = [];
        $locale = app()->getLocale();
        app()->setLocale('en');

        try {
            $this->environment();
            $this->folders();
            $this->assets();
            if ($this->database()) {
                $this->migrations();
                $this->company();
                $this->server();
            }
            $this->operations();
        } finally {
            app()->setLocale($locale);
        }

        return $this->rows;
    }

    /** @param  array<int, array{status: string}>  $rows */
    public static function count(array $rows, string $status): int
    {
        return count(array_filter($rows, fn ($r) => $r['status'] === $status));
    }

    private function add(string $key, string $status, string $label, string $detail = '', string $fix = ''): void
    {
        $this->rows[] = compact('key', 'status', 'label', 'detail', 'fix');
    }

    private function environment(): void
    {
        $this->add('version', self::OK, 'mon-o-lith '.Version::current(), 'PHP '.PHP_VERSION.' · Laravel '.app()->version().' · '.app()->environment());

        $hasFile = is_file(base_path('.env'));
        $this->add('env', $hasFile || filled(getenv('APP_KEY')) ? self::OK : self::FAIL, 'Settings file (.env)',
            $hasFile ? '.env' : 'no .env file and no APP_KEY in the environment', $hasFile ? '' : 'cp .env.example .env');
        $this->add('key', filled(config('app.key')) ? self::OK : self::FAIL, 'Application key', filled(config('app.key')) ? '' : 'APP_KEY is empty: sessions and encrypted data cannot work', 'php artisan key:generate');
        if (app()->isProduction()) {
            $this->add('debug', config('app.debug') ? self::FAIL : self::OK, 'Debug mode off', config('app.debug') ? 'APP_DEBUG=true shows secrets in error pages' : '', 'APP_DEBUG=false in .env');
        }
    }

    private function folders(): void
    {
        $bad = [];
        foreach ([storage_path('app'), storage_path('logs'), storage_path('framework/cache'), storage_path('framework/sessions'), storage_path('framework/views'), base_path('bootstrap/cache')] as $dir) {
            if (! is_dir($dir) || ! is_writable($dir)) {
                $bad[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $dir);
            }
        }
        $this->add('folders', $bad === [] ? self::OK : self::FAIL, 'Writable folders (storage, bootstrap/cache)', $bad === [] ? '' : 'not writable: '.implode(', ', $bad), 'give the web server user write access: chmod -R ug+rwX storage bootstrap/cache');
    }

    private function assets(): void
    {
        $built = is_file(public_path('build/manifest.json'));
        $this->add('assets', $built ? self::OK : self::FAIL, 'Built front end (public/build)', $built ? '' : 'the pages have no styles or scripts until it is built', 'npm install && npm run build');
        $this->add('vendor', is_dir(base_path('vendor/minishlink')) && is_dir(base_path('vendor/bacon')) ? self::OK : self::WARN, 'Composer libraries (push, QR codes)',
            is_dir(base_path('vendor/minishlink')) && is_dir(base_path('vendor/bacon')) ? '' : 'a library is missing: composer install', 'composer install --no-dev --optimize-autoloader');
    }

    /** @return bool whether the database can be used by the checks that follow */
    private function database(): bool
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->add('database', self::FAIL, 'Database connection', mb_substr(strtok($e->getMessage(), "\n") ?: 'cannot connect', 0, 200), 'check DB_* in .env (and that the database server is running)');

            return false;
        }
        $this->add('database', self::OK, 'Database connection', DB::connection()->getDriverName().' · '.DB::connection()->getDatabaseName());

        return true;
    }

    private function migrations(): void
    {
        try {
            $migrator = app('migrator');
            $files = array_keys($migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths())));
            $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $pending = array_diff($files, $ran);
        } catch (Throwable $e) {
            $this->add('migrations', self::FAIL, 'Database tables', 'cannot read the migrations table', 'php artisan migrate --force');

            return;
        }
        $this->add('migrations', $pending === [] ? self::OK : self::FAIL, 'Database tables up to date', $pending === [] ? '' : count($pending).' migration(s) not run yet', 'php artisan migrate --force');
    }

    private function company(): void
    {
        $installed = app(Settings::class)->installed();
        $this->add('pack', $installed ? self::OK : self::WARN, 'Company pack installed',
            $installed ? (string) setting('company.name') : 'the Hub is empty: nobody can sign in yet', 'php artisan pack:new <name>, then php artisan pack:install packs/<name>');
        if ($installed && setting('pack.slug') === 'demo' && (app()->isProduction() || config('portal.local_auth'))) {
            $this->add('demo', self::FAIL, 'Not the demo pack', 'the demo accounts have the password "password"', 'install your own pack: php artisan pack:install packs/<name>');
        }
    }

    /** What the browser-side system check shows, so that both agree. */
    private function server(): void
    {
        foreach (app(SystemCheck::class)->report(cli: true) as $row) {
            if (in_array($row['key'], ['scheduler'], true)) {
                continue; // reported with the operations below
            }
            $status = $row['ok'] ? self::OK : (($row['optional'] ?? false) ? self::WARN : self::FAIL);
            $this->add('sys.'.$row['key'], $status, (string) $row['label'], $row['ok'] && ! in_array($row['key'], ['db', 'mail', 'sso'], true) ? '' : (string) $row['detail']);
        }
    }

    private function operations(): void
    {
        $scheduler = null;
        try {
            $scheduler = app(SchedulerHealth::class)->status();
        } catch (Throwable) {
            // no database: already reported
        }
        if ($scheduler !== null) {
            $this->add('scheduler', $scheduler === 'ok' ? self::OK : ($scheduler === 'never' ? self::WARN : self::FAIL), 'Scheduler (reminders, clean-up, sync)',
                match ($scheduler) {
                    'ok' => 'running',
                    'never' => 'has not run yet: add the every-minute job below',
                    default => $scheduler.': nothing has run for a while',
                }, $scheduler === 'ok' ? '' : '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1');
        }
        $this->add('health_token', filled(config('portal.health.token')) ? self::OK : self::WARN, 'Monitoring address (/health)',
            filled(config('portal.health.token')) ? 'on' : 'off until HEALTH_TOKEN is set', 'HEALTH_TOKEN=$(openssl rand -hex 24) in .env');
        if (app()->isProduction()) {
            $channel = (string) config('logging.default');
            $this->add('log', $channel === 'daily' ? self::OK : self::WARN, 'Log files rotate', 'LOG_CHANNEL='.$channel.($channel === 'daily' ? '' : ': one file that only grows'), 'LOG_CHANNEL=daily and LOG_DAILY_DAYS=14');
            if (config('portal.local_auth') && filled(config('services.microsoft.client_id'))) {
                $this->add('local_auth', self::WARN, 'Password sign-in switched off once Entra works', 'ENABLE_LOCAL_AUTH is still true', 'ENABLE_LOCAL_AUTH=false in .env');
            }
        }
    }
}
