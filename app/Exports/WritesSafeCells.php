<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Writes rows so that nothing a person typed can turn into a formula.
 *
 * PhpSpreadsheet's default binder makes a string that starts with "=" a live formula, which in a title or a
 * job title would be a way to run `=HYPERLINK(...)` on the machine of whoever opens the export. Strings are
 * therefore written as explicit text cells; whole numbers and decimals stay numbers.
 */
trait WritesSafeCells
{
    /** @param array<int, array<int, mixed>> $rows */
    protected function writeRows(Worksheet $sheet, array $rows, int $firstRow = 1): void
    {
        foreach (array_values($rows) as $r => $row) {
            foreach (array_values($row) as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $cell = Coordinate::stringFromColumnIndex($c + 1).($firstRow + $r);
                if (is_int($value) || is_float($value)) {
                    $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                }
            }
        }
    }
}
