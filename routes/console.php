<?php

use Illuminate\Support\Facades\Schedule;

// A public demo: today's model before the first visitor asks for it, and copies nobody uses any more.
Schedule::command('hub:demo-model')->everyTenMinutes()->when(fn () => (bool) config('portal.demo.public'));

// Nightly Microsoft 365 directory sync (does nothing until switched on in Admin → Settings).
Schedule::command('entra:sync')->dailyAt('02:15')->withoutOverlapping();

// Keep repeating room bookings materialised 12 months ahead.
Schedule::command('rooms:extend-series')->dailyAt('02:45')->withoutOverlapping();

// Personal reminders: deliver the ones that have come due.
Schedule::command('reminders:dispatch')->everyMinute()->withoutOverlapping(5);

// Equipment and vehicles: remind the people who still have something that was due back.
Schedule::command('assets:remind-overdue')->everyFifteenMinutes()->withoutOverlapping(10);

// Boards: forget deleted items that every browser has had time to hear about.
Schedule::command('boards:prune')->dailyAt('03:30')->withoutOverlapping();

// Visitors: delete records older than the retention period (personal data).
Schedule::command('visitors:purge')->dailyAt('03:45')->withoutOverlapping();
Schedule::command('presence:purge')->dailyAt('03:50')->withoutOverlapping();

// Equipment and vehicles: insurance, KTEO, services… coming up or overdue (each step is announced once).
Schedule::command('assets:remind-deadlines')->dailyAt('07:30')->withoutOverlapping();

// Personal data: delete what the Hub collected once it is old, and anonymise people who left long ago.
Schedule::command('privacy:prune')->dailyAt('04:00')->withoutOverlapping();
Schedule::command('notifications:digest')->hourlyAt(5)->withoutOverlapping();
Schedule::command('privacy:anonymise-leavers')->dailyAt('04:15')->withoutOverlapping();

// A backup every night (only when BACKUP_ENABLED=true; see docs/BACKUP.md).
Schedule::command('hub:backup')->dailyAt('01:30')->withoutOverlapping(120)->when(fn () => (bool) config('portal.backup.enabled'));

// Rooms that ask for check-in: remind, then give the room away when nobody came.
Schedule::command('rooms:release-no-shows')->everyMinute()->withoutOverlapping(5);

// Announcements that asked to ring the bell (and the phones) do it once, when they start.
Schedule::command('announcements:publish')->everyMinute()->withoutOverlapping(5);

// Proof that the scheduler works: Administration → Health reads it.
Schedule::command('hub:heartbeat')->everyMinute();
