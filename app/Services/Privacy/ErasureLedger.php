<?php

namespace App\Services\Privacy;

/**
 * A list of who was erased and when, kept outside the database, so that a restored backup does not bring back what was
 * legitimately deleted since it was made (GDPR: erasure must survive a restore). It holds only numbers and dates, no personal
 * data: "user 12 was anonymised", "visitor 340 was erased". A restore replays it.
 */
class ErasureLedger
{
    public const USER = 'user';

    public const VISITOR = 'visitor';

    public function path(): string
    {
        return storage_path('app/ledger/erasures.ndjson');
    }

    public function record(string $type, int $id): void
    {
        $dir = dirname($this->path());
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->path(), json_encode(['type' => $type, 'id' => $id, 'at' => now()->utc()->toIso8601String()])."\n", FILE_APPEND | LOCK_EX);
    }

    /** @return array<int, array{type: string, id: int, at: string}> */
    public function entries(): array
    {
        return $this->parse(is_file($this->path()) ? (string) file_get_contents($this->path()) : '');
    }

    /** @return array<int, array{type: string, id: int, at: string}> */
    public function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $row = json_decode(trim($line), true);
            if (is_array($row) && in_array($row['type'] ?? null, [self::USER, self::VISITOR], true) && is_int($row['id'] ?? null)) {
                $out[$row['type'].':'.$row['id']] ??= ['type' => $row['type'], 'id' => $row['id'], 'at' => (string) ($row['at'] ?? '')];
            }
        }

        return array_values($out);
    }

    /** Keep everything from both lists (a backup taken elsewhere may know of erasures this server does not). */
    public function merge(string $archivedText): int
    {
        $all = $this->parse($this->path() && is_file($this->path()) ? (string) file_get_contents($this->path()) : '');
        $known = array_map(fn ($e) => $e['type'].':'.$e['id'], $all);
        $added = 0;
        foreach ($this->parse($archivedText) as $e) {
            if (! in_array($e['type'].':'.$e['id'], $known, true)) {
                $all[] = $e;
                $added++;
            }
        }
        if ($added > 0) {
            $dir = dirname($this->path());
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            file_put_contents($this->path(), implode('', array_map(fn ($e) => json_encode($e)."\n", $all)), LOCK_EX);
        }

        return $added;
    }
}
