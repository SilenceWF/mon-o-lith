<?php

// Installable app (manifest, icons, offline page) and Web Push. Loaded at the end of routes/web.php.

use App\Http\Controllers\PushController;
use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/pwa/{name}-{size}.png', [PwaController::class, 'icon'])->where('name', 'icon|icon-maskable|apple-touch-icon|badge')->whereNumber('size')->name('pwa.icon');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');

Route::middleware(['auth', 'throttle:30,1'])->prefix('push')->name('push.')->group(function () {
    Route::post('/subscribe', [PushController::class, 'subscribe'])->name('subscribe');
    Route::post('/unsubscribe', [PushController::class, 'unsubscribe'])->name('unsubscribe');
    Route::post('/test', [PushController::class, 'test'])->middleware('throttle:5,1')->name('test');
});
