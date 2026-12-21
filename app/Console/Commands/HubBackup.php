<?php

namespace App\Console\Commands;

use App\Services\Backup\Backup;
use Illuminate\Console\Command;
use Throwable;

/** One zip with the database, the uploaded files and the company pack. See docs/BACKUP.md. */
class HubBackup extends Command
{
    protected $signature = 'hub:backup
        {--password= : Encrypt with this password (default: BACKUP_PASSWORD in .env; prefer the .env, a command line can be seen by others)}
        {--no-password : Do not encrypt, even though BACKUP_PASSWORD is set}
        {--with-env : Include the .env file (encrypted archives only)}
        {--no-copy : Do not make the second copy (BACKUP_COPY_TO)}';

    protected $description = 'Make a backup: database, uploaded files and company pack in one (optionally encrypted) zip';

    public function handle(Backup $backup): int
    {
        $password = $this->option('no-password') ? '' : ($this->option('password') ?: null);
        try {
            $result = $backup->create(by: app()->runningInConsole() && $this->input->isInteractive() ? 'command' : 'schedule', password: $password === '' ? null : $password,
                withEnv: (bool) $this->option('with-env'), copy: ! $this->option('no-copy'));
        } catch (Throwable $e) {
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
        if ($this->option('no-password') && config('portal.backup.password')) {
            $this->warn('Not encrypted, as asked. The archive holds personal data: keep it somewhere only administrators can read.');
        }

        $this->info('Backup ready: '.$result['path']);
        $this->line(sprintf('  %s · %d tables, %s rows, %d files · %s', $this->size($result['size']), $result['tables'], number_format($result['rows']), $result['files'], $result['encrypted'] ? 'encrypted (AES-256)' : 'NOT encrypted'));
        if (! $result['encrypted']) {
            $this->warn('  Set BACKUP_PASSWORD in .env so that backups are encrypted: they hold names, emails and visitors.');
        }
        if ($result['copy'] !== null) {
            $result['copy']['ok'] ? $this->line('  Copied to '.$result['copy']['to']) : $this->error('  The second copy to '.$result['copy']['to'].' failed: '.$result['copy']['error']);
        }
        if ($result['pruned'] > 0) {
            $this->line("  Removed {$result['pruned']} older backup(s) (keeping ".(int) config('portal.backup.keep').').');
        }

        return $result['copy'] !== null && ! $result['copy']['ok'] ? self::FAILURE : self::SUCCESS;
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : max(1, round($bytes / 1024)).' KB';
    }
}
