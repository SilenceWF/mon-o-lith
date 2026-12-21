<?php

// Visitors: people expected at the front desk. Loaded at the end of routes/web.php (inside the "web" group).
// Who may open each page is checked by the component (and again on every action).

use App\Http\Controllers\VisitorBadgeController;
use App\Livewire\Visitors\Desk;
use App\Livewire\Visitors\Index;
use Illuminate\Support\Facades\Route;

Route::prefix('visitors')->name('visitors.')->middleware('auth')->group(function () {
    Route::livewire('/', Index::class)->name('index');
    Route::livewire('/desk', Desk::class)->name('desk');
    Route::get('/badges', [VisitorBadgeController::class, 'sheet'])->middleware('throttle:30,1')->name('badges');
    Route::get('/badge/{visitor}', [VisitorBadgeController::class, 'show'])->whereNumber('visitor')->middleware('throttle:60,1')->name('badge');
});
