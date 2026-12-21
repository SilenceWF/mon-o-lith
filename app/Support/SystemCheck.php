<?php

namespace App\Support;

use App\Services\Assets\Qr;
use App\Services\Backup\Backup;
use App\Services\Health\SchedulerHealth;
use App\Services\Push\Push;
use Illuminate\Support\Facades\DB;

/**
 * Checks the server for what the platform needs. Used by Admin → Settings and to turn
 * low-level failures (e.g. a missing PHP extension) into a message an admin can act on.
 */
class SystemCheck
{
    /** PHP extensions and what breaks without them. */
    public const EXTENSIONS = [
        'zip' => 'zip',        // .xlsx files and company pack .zip uploads
        'xml' => 'excel',
        'xmlreader' => 'excel',
        'simplexml' => 'excel',
        'gd' => 'pdf',         // images in PDFs and spreadsheets
        'mbstring' => 'core',
        'intl' => 'core',
        'fileinfo' => 'core',
        'openssl' => 'core',
    ];

    public function loaded(string $extension): bool
    {
        return extension_loaded($extension);
    }

    /** @return string[] missing extensions needed for a feature ('excel', 'pdf', 'core') */
    public function missingFor(string $feature): array
    {
        return array_values(array_filter(
            array_keys(array_filter(self::EXTENSIONS, fn ($f) => $f === $feature)),
            fn ($ext) => ! $this->loaded($ext),
        ));
    }

    /** Every check, for the Settings page. */
    public function report(bool $cli = false): array
    {
        $db = DB::connection();
        $driver = $db->getDriverName();
        $pdo = 'pdo_'.($driver === 'mariadb' ? 'mysql' : $driver);

        $rows = [];
        foreach (array_merge(array_keys(self::EXTENSIONS), [$pdo]) as $ext) {
            $rows[] = ['key' => 'ext', 'label' => 'PHP: '.$ext, 'ok' => $this->loaded($ext),
                'detail' => $this->loaded($ext) ? '' : __('admin.system.needed_for.'.(self::EXTENSIONS[$ext] ?? 'core'))];
        }
        $https = str_starts_with((string) config('app.url'), 'https://');
        $secure = $cli ? $https : request()->isSecure(); // a command line cannot see how the browser connects
        $rows[] = ['key' => 'https', 'label' => __('admin.system.https'), 'ok' => $https && $secure, 'optional' => ! $https,
            'detail' => match (true) {
                $https && $secure => config('app.url'),
                $https => __('admin.system.https_not_seen', ['url' => config('app.url')]),
                default => __('admin.system.https_off', ['url' => config('app.url')]),
            }];
        if ($https && ! config('session.secure')) {
            $rows[] = ['key' => 'cookie', 'label' => __('admin.system.secure_cookie'), 'ok' => false, 'optional' => true, 'detail' => 'SESSION_SECURE_COOKIE=true'];
        }
        if (config('app.debug') && app()->environment('production')) {
            $rows[] = ['key' => 'debug', 'label' => __('admin.system.debug'), 'ok' => false, 'detail' => 'APP_DEBUG=false'];
        }
        // What an update brings with `composer install`: a Hub updated without it still works, but these features sit out.
        $push = app(Push::class);
        $rows[] = ['key' => 'push', 'label' => __('admin.system.push'), 'ok' => $push->available(), 'optional' => true,
            'detail' => match (true) {
                ! config('portal.push.enabled') => __('admin.system.push_off'),
                ! $push->libraryInstalled() => __('admin.system.composer_missing'),
                default => __('admin.system.push_needs_https'),
            }];
        $rows[] = ['key' => 'qr', 'label' => __('admin.system.qr'), 'ok' => app(Qr::class)->available(), 'optional' => true, 'detail' => __('admin.system.composer_missing')];
        $rows[] = ['key' => 'icons', 'label' => __('admin.system.icons'), 'ok' => app(PwaIcon::class)->available(), 'optional' => true, 'detail' => 'PHP: gd'];
        $scheduler = app(SchedulerHealth::class)->status();
        $rows[] = ['key' => 'scheduler', 'label' => __('admin.health.scheduler'), 'ok' => $scheduler === 'ok', 'detail' => $scheduler === 'ok' ? __('admin.health.status.ok') : __('admin.health.fix_'.$scheduler)];
        $rows[] = ['key' => 'php', 'label' => 'PHP '.PHP_VERSION, 'ok' => version_compare(PHP_VERSION, '8.3.0', '>='), 'detail' => ''];
        $rows[] = ['key' => 'storage', 'label' => __('admin.system.storage'), 'ok' => is_writable(storage_path('app')), 'detail' => storage_path('app')];
        $exposed = $driver === 'sqlite' && $this->sqliteExposed((string) $db->getConfig('database'));
        $rows[] = ['key' => 'db', 'label' => __('admin.system.database'), 'ok' => ! $exposed, 'detail' => match (true) {
            $exposed => __('admin.system.database_exposed', ['path' => $db->getConfig('database')]),
            $driver === 'sqlite' => 'SQLite · '.$db->getConfig('database'),
            default => strtoupper($driver).' · '.$db->getConfig('host').' / '.$db->getConfig('database'),
        }];
        $backup = app(Backup::class);
        $age = $backup->ageDays();
        $stale = (int) config('portal.backup.stale_days', 3);
        $encrypted = filled(config('portal.backup.password'));
        $rows[] = ['key' => 'backup', 'label' => __('admin.system.backup'), 'ok' => $age !== null && $age <= $stale && $encrypted, 'optional' => true, 'detail' => match (true) {
            $age === null && ! config('portal.backup.enabled') => __('admin.system.backup_off'),
            $age === null => __('admin.system.backup_none'),
            $age > $stale => __('admin.system.backup_old', ['days' => (int) floor($age)]),
            ! $encrypted => __('admin.system.backup_plain'),
            default => __('admin.system.backup_ok', ['when' => now()->subDays($age)->diffForHumans()]),
        }];
        $mail = app(MailStatus::class);
        $rows[] = ['key' => 'mail', 'label' => __('admin.system.mail'), 'ok' => $mail->canSend(), 'optional' => true,
            'detail' => $mail->configured()
                ? $mail->mailer().' · '.$mail->from().' · '.($mail->enabled() ? __('admin.mail.on') : __('admin.mail.off'))
                : $mail->mailer().($mail->missing() !== ['MAIL_MAILER'] ? ' · '.__('admin.mail.missing', ['keys' => implode(', ', $mail->missing())]) : '')];
        if (app(Settings::class)->get('pack.slug') === 'demo' && (app()->isProduction() || config('portal.local_auth'))) {
            // The demo accounts have the password "password": fine to try, never to keep.
            $rows[] = ['key' => 'demo', 'label' => __('admin.system.demo_pack'), 'ok' => false, 'detail' => __('admin.system.demo_pack_detail')];
        }
        if (filled(config('services.microsoft.client_id')) && in_array((string) config('services.microsoft.tenant'), ['', 'common', 'organizations', 'consumers'], true)) {
            $rows[] = ['key' => 'tenant', 'label' => __('admin.system.tenant'), 'ok' => false, 'optional' => true, 'detail' => 'MICROSOFT_TENANT_ID'];
        }
        $rows[] = ['key' => 'sso', 'label' => __('admin.system.sso'), 'ok' => filled(config('services.microsoft.client_id')),
            'detail' => filled(config('services.microsoft.client_id')) ? 'Microsoft Entra ID' : '—', 'optional' => true];

        return $rows;
    }

    /**
     * A SQLite file inside the application folder but outside database/ and storage/ can end up in
     * git (and in a public repository) with `git add .`. Keep it in database/ or outside the app.
     */
    public function sqliteExposed(string $path): bool
    {
        if ($path === ':memory:' || str_contains($path, 'mode=memory') || str_starts_with($path, 'file:')) {
            return false;
        }
        $real = realpath($path) ?: $path;
        $norm = fn (string $p) => rtrim(str_replace('\\', '/', strtolower($p)), '/').'/';
        $file = rtrim($norm($real), '/');
        if (! str_starts_with($file, $norm(base_path()))) {
            return false;
        }

        return ! str_starts_with($file, $norm(database_path())) && ! str_starts_with($file, $norm(storage_path()));
    }
}
