<?php

namespace App\Exports;

use App\Models\Booking;
use App\Services\Rooms\Zone;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bookings in a range as a readable Excel sheet (rooms.export). */
class RoomsBookingsExport
{
    /** @return array{0: string[], 1: array<int, array<int, string|int|null>>} headers and rows */
    public function table(string $from, string $to, ?int $roomId = null): array
    {
        $start = Zone::dayStartUtc($from);
        $end = Zone::dayStartUtc($to)->addDay();

        $rows = Booking::query()->with(['room.area', 'owner:id,name,email', 'type'])
            ->whereIn('status', [Booking::CONFIRMED, Booking::TENTATIVE])
            ->when($roomId, fn ($q) => $q->where('room_id', $roomId))
            ->overlapping($start, $end)->orderBy('starts_at')->get()
            ->map(fn (Booking $b) => [
                local_dt($b->starts_at, 'd/m/Y'), local_dt($b->starts_at, 'H:i'), local_dt($b->ends_at, 'H:i'), $b->durationMinutes(),
                $b->room->area?->label(), $b->room->label(), $b->title, $b->type?->label(), $b->owner?->name, $b->owner?->email,
                $b->attendees, __('rooms.status.'.$b->status), $b->series_id ? __('rooms.yes') : '', $b->description,
            ])->all();

        $headers = array_map(fn ($k) => __('rooms.export.'.$k), ['date', 'start', 'end', 'minutes', 'area', 'room', 'title_col', 'type', 'for', 'email', 'attendees', 'status', 'repeating', 'description']);

        return [$headers, $rows];
    }

    public function download(string $from, string $to, ?int $roomId = null): StreamedResponse
    {
        [$headers, $rows] = $this->table($from, $to, $roomId);
        $book = new Spreadsheet;
        $book->getProperties()->setTitle(__('rooms.export.title'))->setCompany((string) setting('company.legal_name', setting('company.name')));
        $sheet = $book->getActiveSheet()->setTitle(mb_substr(__('rooms.export.title'), 0, 31));
        $sheet->fromArray($headers, null, 'A1');
        if ($rows) {
            $sheet->fromArray($rows, null, 'A2', true);
        }
        $last = Coordinate::stringFromColumnIndex(count($headers));
        $head = $sheet->getStyle("A1:{$last}1");
        $head->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ltrim((string) setting('branding.colors.light.header', '#3A1838'), '#'));
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$last}".max(1, count($rows) + 1));
        for ($c = 1; $c <= count($headers); $c++) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
        $writer = new Xlsx($book);

        return response()->streamDownload(fn () => $writer->save('php://output'), "bookings-$from-$to.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
