<?php

namespace App\Http\Controllers\Rooms;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Ics;
use Illuminate\Http\Request;

class IcsController extends Controller
{
    /** One booking as a calendar file, for people who may see it. */
    public function booking(Request $request, Booking $booking, Bookings $bookings, Ics $ics)
    {
        abort_unless($bookings->canView($request->user(), $booking), 403);
        abort_if(in_array($booking->status, [Booking::CANCELLED, Booking::REJECTED], true), 404);

        return response($ics->booking($booking->load(['room.area', 'type'])), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="booking-'.$booking->id.'.ics"',
        ]);
    }
}
