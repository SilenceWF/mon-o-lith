<?php

// Background pictures. Required at the end of routes/web.php.

use App\Http\Controllers\BackgroundController;
use Illuminate\Support\Facades\Route;

Route::get('/bg/pack/{file}', [BackgroundController::class, 'pack'])
    ->where('file', '[a-z0-9_-]+\.(jpe?g|png|webp|svg)')
    ->name('bg.pack');

Route::get('/bg/me', [BackgroundController::class, 'mine'])->middleware('auth')->name('bg.me');
