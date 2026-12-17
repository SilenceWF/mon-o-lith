<?php

namespace App\Modules\Rooms;

use App\Models\BookingSeries;
use App\Services\Rooms\Bookings;
use Illuminate\Console\Command;

class ExtendSeriesCommand extends Command
{
    protected $signature = 'rooms:extend-series';

    protected $description = 'Create the next occurrences of repeating bookings so the calendar stays booked 12 months ahead';

    public function handle(Bookings $bookings): int
    {
        $made = 0;
        BookingSeries::where('is_ended', false)->with(['room', 'owner'])->each(function (BookingSeries $series) use ($bookings, &$made) {
            $made += $bookings->extendSeries($series);
        });
        $this->info("Created $made occurrence(s).");

        return self::SUCCESS;
    }
}
