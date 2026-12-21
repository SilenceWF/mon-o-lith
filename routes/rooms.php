<?php

// Meeting rooms. Loaded at the end of routes/web.php (inside the "web" group).

use App\Http\Controllers\Rooms\ExportController;
use App\Http\Controllers\Rooms\IcsController;
use App\Livewire\Rooms\Approvals;
use App\Livewire\Rooms\Calendar;
use App\Livewire\Rooms\Display;
use App\Livewire\Rooms\Door;
use App\Livewire\Rooms\Find;
use App\Livewire\Rooms\Manage;
use App\Livewire\Rooms\Mine;
use App\Livewire\Rooms\Stickers;
use Illuminate\Support\Facades\Route;

// The QR sticker on a door: check in to the meeting that is on, or take a free room. The code is secret and can be replaced.
Route::livewire('/r/{token}', Door::class)->middleware('throttle:60,1')->where('token', '[A-Za-z0-9]{8,40}')->name('rooms.door');

Route::prefix('rooms')->name('rooms.')->group(function () {
    // Open to visitors: they get the free / busy board (the component decides what each person may see).
    Route::livewire('/', Calendar::class)->middleware('throttle:120,1')->name('index');

    Route::livewire('/find', Find::class)->middleware('auth')->name('find');
    Route::livewire('/mine', Mine::class)->middleware('auth')->name('mine');
    Route::livewire('/approvals', Approvals::class)->middleware('auth')->name('approvals');
    Route::livewire('/manage', Manage::class)->middleware(['auth', 'can:rooms.manage'])->name('manage');
    Route::livewire('/stickers', Stickers::class)->middleware(['auth', 'can:rooms.manage'])->name('stickers');

    Route::get('/booking/{booking}/ics', [IcsController::class, 'booking'])->middleware('auth')->name('ics');
    Route::get('/export.xlsx', ExportController::class)->middleware(['auth', 'can:rooms.export'])->name('export');

    // The tablet at the door: a signed link that also carries the room's secret (see Room::displayUrl()).
    Route::livewire('/display/{room}', Display::class)->middleware(['throttle:120,1', 'signed'])->name('display');
});
