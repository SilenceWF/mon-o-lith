<?php

// The visitor's ticket (reached from the invitation email). Loaded at the end of routes/web.php. The address holds a long secret.

use App\Http\Controllers\VisitorTicketController;
use Illuminate\Support\Facades\Route;

Route::get('/v/{token}', [VisitorTicketController::class, 'show'])->middleware('throttle:60,1')->name('visitors.ticket');
Route::post('/v/{token}/briefing', [VisitorTicketController::class, 'briefing'])->middleware('throttle:20,1')->name('visitors.ticket.briefing');
Route::post('/v/{token}/arrived', [VisitorTicketController::class, 'arrived'])->middleware(['auth', 'throttle:60,1'])->name('visitors.ticket.arrived');
