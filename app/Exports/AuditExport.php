<?php

namespace App\Exports;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The audit trail as a file, for auditors: CSV or Excel, one row per entry, with the hash chain
 * (previous hash and hash) so the file itself can be checked against the log.
 */
class AuditExport
{
    /** Most rows one file holds; filter by date to export more in parts. */
    public const MAX_ROWS = 50000;

    /** @param  callable(string): string  $label  human-readable name of an action */
    public function __construct(private Builder $query, private $label) {}

    /** @return string[] */
    public static function headers(): array
    {
        return [
            '#', __('admin.audit.when'), __('admin.audit.action'), __('admin.audit.action_name'), __('admin.audit.actor'), __('admin.audit.actor_email'),
            __('admin.audit.target'), __('admin.audit.subject'), 'IP', __('admin.audit.details'), __('admin.audit.prev_hash'), __('admin.audit.hash'),
        ];
    }

    /** @return iterable<int, array<int, string|int|null>> newest first, at most MAX_ROWS */
    public function rows(): iterable
    {
        $label = $this->label;
        $left = self::MAX_ROWS;
        $lastId = null;

        while ($left > 0) {
            $batch = (clone $this->query)->with(['actor', 'target'])
                ->when($lastId, fn (Builder $q) => $q->where('id', '<', $lastId))
                ->reorder('id', 'desc')->limit(min(500, $left))->get();
            if ($batch->isEmpty()) {
                return;
            }

            /** @var AuditLog $log */
            foreach ($batch as $log) {
                yield [
                    $log->id,
                    local_dt($log->created_at, 'Y-m-d H:i:s'),
                    $log->action,
                    $label($log->action),
                    $log->actor?->name,
                    $log->actor?->email,
                    $log->target?->name,
                    $log->subject_type ? $log->subject_type.' #'.$log->subject_id : null,
                    $log->ip_address,
                    $log->metadata ? json_encode($log->metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    $log->prev_hash,
                    $log->hash,
                ];
            }
            $lastId = $batch->last()->id;
            $left -= $batch->count();
        }
    }

    public function csv(string $filename): StreamedResponse
    {
        return response()->streamDownload(fn () => $this->writeCsv(fopen('php://output', 'w')), $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param  resource  $out */
    private function writeCsv($out): void
    {
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads Greek correctly
        fputcsv($out, self::headers(), ',', '"', '');
        foreach ($this->rows() as $row) {
            fputcsv($out, array_map(fn ($v) => $this->safe($v), $row), ',', '"', '');
        }
        fclose($out);
    }

    /** The same file written to a temporary path (so its SHA-256 can be written into the trail before it is handed out). */
    public function toFile(string $format): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'hub-audit-');
        if ($format === 'csv') {
            $this->writeCsv(fopen($path, 'wb'));
        } else {
            $this->workbook()->save($path);
        }

        return $path;
    }

    public function xlsx(string $filename): StreamedResponse
    {
        $book = $this->workbook();

        return response()->streamDownload(fn () => $book->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function workbook(): Xlsx
    {
        $book = new Spreadsheet;
        $book->getProperties()->setTitle(__('admin.audit.title'))->setCompany((string) setting('company.legal_name', setting('company.name')));
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(__('admin.audit.title'), 0, 31));

        $headers = self::headers();
        $sheet->fromArray($headers, null, 'A1');
        $r = 2;
        foreach ($this->rows() as $row) {
            $sheet->fromArray(array_map(fn ($v) => $v === null ? null : (string) $this->safe($v), $row), null, 'A'.$r++, true);
        }

        $last = Coordinate::stringFromColumnIndex(count($headers));
        $head = $sheet->getStyle("A1:{$last}1");
        $head->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ltrim((string) setting('branding.colors.light.header', '#3A1838'), '#'));
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$last}".max(1, $r - 1));
        foreach (range(1, count($headers)) as $c) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        return new Xlsx($book);
    }

    /** Spreadsheet programs run text that starts with = + - @ as a formula; names and details come from users. */
    private function safe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
