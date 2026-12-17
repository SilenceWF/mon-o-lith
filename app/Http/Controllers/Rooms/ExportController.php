<?php

namespace App\Http\Controllers\Rooms;

use App\Exports\RoomsBookingsExport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    /** Bookings in a date range (and optionally one room) as an Excel file: rooms.export. */
    public function __invoke(Request $request, RoomsBookingsExport $export)
    {
        $data = $request->validate([
            'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from', 'room' => 'nullable|integer|exists:rooms,id',
        ]);
        abort_if((strtotime($data['to']) - strtotime($data['from'])) > 366 * 86400, 422);

        return $export->download($data['from'], $data['to'], $data['room'] ?? null);
    }
}
