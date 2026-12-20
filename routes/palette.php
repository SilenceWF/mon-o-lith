<?php

// Quick actions in the ⌘K box. Loaded at the end of routes/web.php.

use App\Http\Controllers\PaletteController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('palette')->name('palette.')->group(function () {
    Route::get('/search', [PaletteController::class, 'search'])->middleware('throttle:120,1')->name('search');
    Route::get('/actions', [PaletteController::class, 'actions'])->middleware('throttle:120,1')->name('actions');
    Route::post('/run', [PaletteController::class, 'run'])->middleware('throttle:30,1')->name('run');
});
