<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Simple, readable Excel workbooks: one styled table per sheet, sent as a download. */
class Table
{
    private Spreadsheet $book;

    private bool $first = true;

    public function __construct(string $title)
    {
        $this->book = new Spreadsheet;
        $this->book->getProperties()->setTitle($title)->setCompany((string) setting('company.legal_name', setting('company.name')));
    }

    /** Add a sheet with a bold header row; $late marks rows (0-based) to highlight in red. */
    public function sheet(string $name, array $headers, array $rows, array $late = []): self
    {
        $sheet = $this->first ? $this->book->getActiveSheet() : $this->book->createSheet();
        $this->first = false;
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $name), 0, 31));
        $sheet->fromArray($headers, null, 'A1');
        if ($rows) {
            $sheet->fromArray(array_map('array_values', $rows), null, 'A2', true);
        }
        $this->style($sheet, count($headers), count($rows), $late);

        return $this;
    }

    public function download(string $filename): StreamedResponse
    {
        $this->book->setActiveSheetIndex(0);
        $writer = new Xlsx($this->book);

        return response()->streamDownload(fn () => $writer->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function style(Worksheet $sheet, int $cols, int $rows, array $late): void
    {
        $last = Coordinate::stringFromColumnIndex($cols);
        $header = $sheet->getStyle("A1:{$last}1");
        $header->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ltrim((string) setting('branding.colors.light.header', '#3A1838'), '#'));
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$last}".max(1, $rows + 1));
        foreach ($late as $i) {
            $sheet->getStyle('A'.($i + 2).":{$last}".($i + 2))->getFont()->getColor()->setRGB('C0322B');
        }
        for ($c = 1; $c <= $cols; $c++) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
    }
}
