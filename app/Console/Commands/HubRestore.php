<?php

namespace App\Console\Commands;

use App\Services\Backup\Backup;
use App\Services\Backup\Restore;
use Illuminate\Console\Command;
use Throwable;

/** Put a backup back. Replaces ALL data of this Hub. See docs/BACKUP.md. */
class HubRestore extends Command
{
    protected $signature = 'hub:restore
        {file : The backup zip (a path, or just the file name inside the backup folder)}
        {--password= : The password of an encrypted backup (default: BACKUP_PASSWORD, else asked)}
        {--dry-run : Only check the archive and say what a restore would do}
        {--force : Do not ask, and allow it in production}
        {--no-safety : Do not make a backup of the current data first}';

    protected $description = 'Restore a backup (replaces ALL data here). Use --dry-run to check a backup without changing anything';

    public function handle(Restore $restore, Backup $backup): int
    {
        $file = (string) $this->argument('file');
        $path = is_file($file) ? $file : $backup->dir().DIRECTORY_SEPARATOR.basename($file);
        if (! is_file($path)) {
            $this->error("No such file: $file");

            return self::FAILURE;
        }
        $password = $this->option('password') ?: config('portal.backup.password') ?: null;
        $check = $restore->inspect($path, $password);
        if ($check['manifest'] === null && $password === null && $this->input->isInteractive() && str_contains(implode(' ', $check['problems']), 'password')) {
            $password = $this->secret('Password of the backup');
            $check = $restore->inspect($path, $password ?: null);
        }

        foreach ($check['warnings'] as $w) {
            $this->warn('! '.$w);
        }
        if ($check['problems'] !== []) {
            foreach ($check['problems'] as $p) {
                $this->error('✗ '.$p);
            }

            return self::FAILURE;
        }
        $m = $check['manifest'];
        $this->info('✓ The backup is complete and readable.');
        $this->line(sprintf('  made %s with version %s on %s · %d tables, %s rows · %s · pack: %s', $m['created_at'], $m['version'], $m['driver'], count($m['tables']),
            number_format(array_sum(array_column($m['tables'], 'rows'))), $m['encrypted'] ? 'encrypted' : 'not encrypted', $m['pack'] ?: '—'));

        if ($this->option('dry-run')) {
            $this->line('Dry run: nothing was changed. A real restore would replace everything in this Hub with the above.');

            return self::SUCCESS;
        }
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('This is a production server: add --force if you really mean to replace all its data.');

            return self::FAILURE;
        }
        if (! $this->option('force')) {
            $this->warn('This replaces ALL data in this Hub (people, bookings, visitors, boards, the audit trail, uploads) with the backup.');
            if ($this->ask('Type restore to go on') !== 'restore') {
                $this->line('Cancelled. Nothing was changed.');

                return self::FAILURE;
            }
        }

        try {
            $result = $restore->run($path, $password ?: null, ! $this->option('no-safety'));
        } catch (Throwable $e) {
            $this->error('The restore stopped: '.$e->getMessage());
            if ($restore->safety) {
                $this->line('What was here before is kept in '.$backup->dir().DIRECTORY_SEPARATOR.$restore->safety.' if the restore had started to change things.');
            }

            return self::FAILURE;
        }

        $this->info(sprintf('Restored %d tables, %s rows and %d files.', $result['tables'], number_format($result['rows']), $result['files']));
        if ($result['safety']) {
            $this->line('  What was here before is kept in '.$result['safety'].' (a restore can be undone with it).');
        }
        if ($result['replayed'] > 0) {
            $this->line("  {$result['replayed']} erasure(s) made after the backup were done again.");
        }
        $result['audit_intact'] ? $this->line('  The audit trail is intact.') : $this->error('  The audit trail does not verify: tell your security contact (php artisan audit:verify).');
        if ($result['env']) {
            $this->warn('  The old .env was saved to '.$result['env'].' (not applied). Copy it to .env if this is a new server.');
        }
        $this->line('  Next: php artisan hub:doctor');

        return $result['audit_intact'] ? self::SUCCESS : self::FAILURE;
    }
}
