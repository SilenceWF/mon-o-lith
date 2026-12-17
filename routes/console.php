<?php

use Illuminate\Support\Facades\Schedule;

// Nightly Microsoft 365 directory sync (does nothing until switched on in Admin → Settings).
Schedule::command('entra:sync')->dailyAt('02:15')->withoutOverlapping();

// Keep repeating room bookings materialised 12 months ahead.
Schedule::command('rooms:extend-series')->dailyAt('02:45')->withoutOverlapping();
