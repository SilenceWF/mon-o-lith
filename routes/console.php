<?php

use Illuminate\Support\Facades\Schedule;

// Nightly Microsoft 365 directory sync (does nothing until switched on in Admin → Settings).
Schedule::command('entra:sync')->dailyAt('02:15')->withoutOverlapping();
