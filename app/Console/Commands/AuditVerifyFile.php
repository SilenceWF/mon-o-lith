<?php

namespace App\Console\Commands;

use App\Services\Audit\Evidence;
use Illuminate\Console\Command;

/** Checks an evidence file (Administration → Audit trail → Evidence file) on its own: every hash, and the links where entries follow each other. */
class AuditVerifyFile extends Command
{
    protected $signature = 'audit:verify-file {file : An evidence file (.ndjson) exported from the audit trail}';

    protected $description = 'Check an exported audit evidence file: every entry hash and the chain links, without the database';

    public function handle(Evidence $evidence): int
    {
        $path = (string) $this->argument('file');
        $result = $evidence->verifyFile($path);
        if ($result['header']) {
            $h = $result['header'];
            $this->line(sprintf('%s · %s · exported %s by %s', $h['company'] ?? '', $h['hub'] ?? '', $h['exported_at'] ?? '?', $h['exported_by']['name'] ?? '?'));
            $this->line(sprintf('%d entries (#%s to #%s)%s · the sha256 of this file is %s', $result['entries'], $h['first_id'] ?? '-', $h['last_id'] ?? '-', $result['contiguous'] ? ', without gaps' : ', filtered (has gaps)', hash_file('sha256', $path)));
        }
        foreach ($result['problems'] as $problem) {
            $this->error('✗ '.$problem);
        }
        if (! $result['ok']) {
            return self::FAILURE;
        }
        $this->info('✓ Every entry matches its hash.');
        $this->info($result['contiguous'] ? "✓ The entries follow each other without a gap: {$result['links_checked']} links checked." : '! This file holds a selection: each entry is authentic, but the file cannot show that nothing else happened in between.');
        $this->line('Compare the sha256 above with the "Audit trail exported" entry of the trail at '.($result['header']['exported_at'] ?? 'the time of export').' to be sure this is the file that was handed out.');

        return self::SUCCESS;
    }
}
