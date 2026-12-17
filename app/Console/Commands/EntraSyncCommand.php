<?php

namespace App\Console\Commands;

use App\Services\EntraSync;
use Illuminate\Console\Command;
use RuntimeException;

class EntraSyncCommand extends Command
{
    protected $signature = 'entra:sync
        {--dry-run : Show what would change without changing anything}
        {--force : Apply deactivations even when the safety brake triggers}';

    protected $description = 'Sync the roster with Microsoft 365 (Entra ID): queue new users for approval, deactivate leavers';

    public function handle(EntraSync $sync): int
    {
        $dry = (bool) $this->option('dry-run');
        if (! $dry && ! $sync->enabled()) {
            $this->warn(__('admin.entra.cli_disabled'));

            return self::SUCCESS;
        }

        try {
            $report = $sync->run($dry, (bool) $this->option('force'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line(__('admin.entra.summary', [
            'accounts' => $report['accounts'], 'eligible' => $report['eligible'], 'skipped' => $report['skipped'],
        ]));
        foreach (['new_candidates', 'linked', 'email_updated', 'reactivate', 'deactivate', 'not_found'] as $key) {
            if ($report[$key]) {
                $this->newLine();
                $this->info(__('admin.entra.report.'.$key).' ('.count($report[$key]).')');
                foreach ($report[$key] as $line) {
                    $this->line('  - '.$line);
                }
            }
        }
        if ($report['brake'] && ! $report['applied_deactivations']) {
            $this->newLine();
            $this->warn(__('admin.entra.brake', ['count' => count($report['deactivate'])]));
        }
        if ($dry) {
            $this->newLine();
            $this->comment(__('admin.entra.dry_run_note'));
        }

        return self::SUCCESS;
    }
}
