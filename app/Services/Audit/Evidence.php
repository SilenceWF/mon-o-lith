<?php

namespace App\Services\Audit;

use App\Exports\AuditExport;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit as AuditTrail;
use App\Support\Version;
use Illuminate\Database\Eloquent\Builder;

/**
 * The audit trail as a file an auditor can check without the Hub. One JSON object per line:
 *
 *   header   what it is: company, who exported it and when, the filters, how many entries, and how the whole trail stood at that moment
 *   entry    every entry with all the fields its hash covers, plus readable names (not covered)
 *   end      the number of entries again, so a file that was cut short is noticed
 *
 * Each entry's hash is sha256 of "prev_hash|actor|target|subject_type|subject_id|action|metadata|ip|user_agent|created_at" (see
 * AuditLog::computeHash and docs/AUDIT.md). `verifyFile()` recomputes them, and where the entries follow each other it checks the links.
 * The file's own SHA-256 is written into the trail when it is exported, so the file as a whole can be matched to that entry.
 */
class Evidence
{
    public const FORMAT = 'mon-o-lith-audit-evidence/1';

    /**
     * Writes the file and says what is in it.
     *
     * @param  array<string, string>  $filters  what the person filtered by (for the header)
     * @return array{path: string, entries: int, first_id: ?int, last_id: ?int, contiguous: bool, sha256: string, chain_ok: bool}
     */
    public function write(Builder $query, array $filters, User $by, ?callable $label = null): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'hub-evidence-');
        $out = fopen($path, 'wb');
        $count = 0;
        $first = $last = null;
        $body = [];

        // Entries first (into a second temp file), because the header carries totals that are only known at the end.
        $bodyPath = (string) tempnam(sys_get_temp_dir(), 'hub-evidence-body-');
        $bodyOut = fopen($bodyPath, 'wb');
        $lastId = 0;
        while (true) {
            $batch = (clone $query)->with(['actor:id,name,email', 'target:id,name,email'])->reorder('id')->where('id', '>', $lastId)->limit(500)->get();
            if ($batch->isEmpty() || $count >= AuditExport::MAX_ROWS) {
                break;
            }
            foreach ($batch as $log) {
                if ($count >= AuditExport::MAX_ROWS) {
                    break;
                }
                fwrite($bodyOut, json_encode($this->entry($log, $label), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n");
                $first ??= $log->id;
                $last = $log->id;
                $count++;
            }
            $lastId = $batch->last()->id;
        }
        fclose($bodyOut);

        $contiguous = $count > 0 && ($last - $first + 1) === $count;
        $tail = AuditLog::query()->orderByDesc('id')->first(['id', 'hash']);
        $broken = AuditTrail::firstBrokenLink();
        $header = [
            'type' => 'header', 'format' => self::FORMAT, 'hub' => 'mon-o-lith '.Version::current(),
            'company' => (string) setting('company.legal_name', setting('company.name', config('app.product'))),
            'exported_at' => now()->utc()->toIso8601String(), 'exported_by' => ['id' => $by->id, 'name' => $by->name], 'timezone' => (string) setting('timezone', config('app.timezone')),
            'filters' => (object) $filters, 'entries' => $count, 'first_id' => $first, 'last_id' => $last, 'contiguous' => $contiguous,
            'trail' => ['entries' => AuditLog::count(), 'last_id' => $tail?->id, 'last_hash' => $tail?->hash],
            'chain' => ['verified' => true, 'ok' => $broken === null, 'broken_at' => $broken],
            'hash' => 'sha256 of: prev_hash | actor_user_id | target_user_id | subject_type | subject_id | action | json(metadata) | ip_address | user_agent | created_at (UTC), joined by "|"',
        ];
        fwrite($out, json_encode($header, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        $in = fopen($bodyPath, 'rb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fwrite($out, json_encode(['type' => 'end', 'entries' => $count])."\n");
        fclose($out);
        @unlink($bodyPath);

        return ['path' => $path, 'entries' => $count, 'first_id' => $first, 'last_id' => $last, 'contiguous' => $contiguous, 'sha256' => (string) hash_file('sha256', $path), 'chain_ok' => $broken === null];
    }

    /** @return array<string, mixed> */
    private function entry(AuditLog $log, ?callable $label): array
    {
        return [
            'type' => 'entry', 'id' => $log->id, 'created_at' => $log->created_at->format('Y-m-d H:i:s'),
            'actor_user_id' => $log->actor_user_id, 'target_user_id' => $log->target_user_id, 'subject_type' => $log->subject_type, 'subject_id' => $log->subject_id,
            'action' => $log->action, 'metadata' => $log->metadata, 'ip_address' => $log->ip_address, 'user_agent' => $log->user_agent,
            'prev_hash' => $log->prev_hash, 'hash' => $log->hash,
            // For people; not part of any hash.
            'action_name' => $label ? $label($log->action) : $log->action, 'actor' => $log->actor?->name, 'target' => $log->target?->name,
            'local_time' => local_dt($log->created_at, 'Y-m-d H:i:s'),
        ];
    }

    /**
     * Checks a file made by write(), without a database.
     *
     * @return array{ok: bool, problems: string[], entries: int, contiguous: bool, header: ?array, links_checked: int}
     */
    public function verifyFile(string $path): array
    {
        $problems = [];
        if (! is_file($path) || ! is_readable($path)) {
            return ['ok' => false, 'problems' => ['The file cannot be read.'], 'entries' => 0, 'contiguous' => false, 'header' => null, 'links_checked' => 0];
        }
        $header = null;
        $entries = 0;
        $links = 0;
        $prev = null;
        $ended = false;
        $line = 0;
        $handle = fopen($path, 'rb');
        while (($text = fgets($handle)) !== false) {
            $line++;
            $row = json_decode(trim($text), true);
            if (! is_array($row)) {
                $problems[] = "Line $line is not valid JSON.";

                continue;
            }
            if ($row['type'] === 'header') {
                if ($header !== null || $line !== 1 || ($row['format'] ?? null) !== self::FORMAT) {
                    $problems[] = 'The header is missing, repeated or of a format this version does not know.';
                }
                $header ??= $row;

                continue;
            }
            if ($row['type'] === 'end') {
                $ended = true;
                if (($row['entries'] ?? -1) !== $entries) {
                    $problems[] = 'The end line says '.($row['entries'] ?? '?')." entries but the file has $entries.";
                }

                continue;
            }
            if ($row['type'] !== 'entry') {
                $problems[] = "Line $line is of an unknown kind.";

                continue;
            }
            $entries++;
            $expected = AuditLog::computeHash($row['prev_hash'] ?? null, [
                'actor_user_id' => $row['actor_user_id'] ?? null, 'target_user_id' => $row['target_user_id'] ?? null, 'subject_type' => $row['subject_type'] ?? null,
                'subject_id' => $row['subject_id'] ?? null, 'action' => $row['action'] ?? '', 'metadata' => $row['metadata'] ?? null,
                'ip_address' => $row['ip_address'] ?? null, 'user_agent' => $row['user_agent'] ?? null, 'created_at' => $row['created_at'] ?? '',
            ]);
            if (! hash_equals($expected, (string) ($row['hash'] ?? ''))) {
                $problems[] = 'Entry #'.($row['id'] ?? '?').' does not match its hash: it was changed.';
            }
            if ($prev !== null && ($row['id'] ?? 0) <= $prev['id']) {
                $problems[] = 'Entry #'.($row['id'] ?? '?').' is out of order.';
            }
            if ($prev !== null && ($row['id'] ?? 0) === $prev['id'] + 1) {
                $links++;
                if (($row['prev_hash'] ?? null) !== $prev['hash']) {
                    $problems[] = 'Entry #'.($row['id'] ?? '?').' does not follow entry #'.$prev['id'].': the chain is broken here.';
                }
            }
            $prev = ['id' => (int) ($row['id'] ?? 0), 'hash' => $row['hash'] ?? null];
        }
        fclose($handle);

        if ($header === null) {
            $problems[] = 'There is no header.';
        } elseif (($header['entries'] ?? -1) !== $entries) {
            $problems[] = 'The header says '.($header['entries'] ?? '?')." entries but the file has $entries.";
        }
        if (! $ended) {
            $problems[] = 'The end line is missing: the file was cut short.';
        }

        return ['ok' => $problems === [], 'problems' => $problems, 'entries' => $entries, 'contiguous' => (bool) ($header['contiguous'] ?? false), 'header' => $header, 'links_checked' => $links];
    }
}
