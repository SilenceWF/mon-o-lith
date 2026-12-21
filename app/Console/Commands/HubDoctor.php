<?php

namespace App\Console\Commands;

use App\Support\Doctor;
use Illuminate\Console\Command;

/** Checks the installation and says what to fix. For the person setting the Hub up, and for the first thing to run when something is wrong. */
class HubDoctor extends Command
{
    protected $signature = 'hub:doctor {--strict : Fail on warnings too} {--json : Print the result as JSON (for monitoring)}';

    protected $description = 'Check this installation (PHP, .env, database, folders, assets, scheduler, mail, sign-in) and say what to fix';

    public function handle(Doctor $doctor): int
    {
        $rows = $doctor->run();
        $fails = Doctor::count($rows, Doctor::FAIL);
        $warns = Doctor::count($rows, Doctor::WARN);
        $failed = $fails > 0 || ($this->option('strict') && $warns > 0);

        if ($this->option('json')) {
            $this->line((string) json_encode(['ok' => ! $failed, 'failures' => $fails, 'warnings' => $warns, 'checks' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $this->newLine();
        foreach ($rows as $row) {
            [$mark, $colour] = match ($row['status']) {
                Doctor::OK => ['✓', 'green'],
                Doctor::WARN => ['!', 'yellow'],
                default => ['✗', 'red'],
            };
            $this->line("  <fg=$colour>$mark</> {$row['label']}".($row['detail'] !== '' ? " <fg=gray>· {$row['detail']}</>" : ''));
            if ($row['status'] !== Doctor::OK && $row['fix'] !== '') {
                $this->line("      <fg=cyan>fix:</> {$row['fix']}");
            }
        }
        $this->newLine();
        $summary = match (true) {
            $fails > 0 => "$fails problem(s) to fix".($warns ? ", $warns warning(s)" : '').'.',
            $warns > 0 => "Nothing is broken. $warns thing(s) worth a look.",
            default => 'Everything is in order.',
        };
        $failed ? $this->error($summary) : $this->info($summary);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
