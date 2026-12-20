<?php

// Equipment and vehicles. Loaded at the end of routes/web.php (inside the "web" group).

use App\Livewire\Assets\Deadlines;
use App\Livewire\Assets\History;
use App\Livewire\Assets\Labels;
use App\Livewire\Assets\Manage;
use App\Livewire\Assets\Mine;
use App\Livewire\Assets\Overview;
use Illuminate\Support\Facades\Route;

Route::prefix('equipment')->name('assets.')->middleware(['auth', 'can:assets.view'])->group(function () {
    Route::livewire('/', Overview::class)->name('index');
    Route::livewire('/mine', Mine::class)->name('mine');
    Route::livewire('/history', History::class)->middleware('can:assets.history')->name('history');
    Route::livewire('/manage', Manage::class)->middleware('can:assets.manage')->name('manage');
    Route::livewire('/deadlines', Deadlines::class)->middleware('can:assets.manage')->name('deadlines');
    Route::livewire('/labels', Labels::class)->middleware('can:assets.manage')->name('labels');

    // What a QR sticker opens: the overview with that item's take or return sheet ready.
    Route::get('/i/{code}', fn (string $code) => redirect()->route('assets.index', ['item' => strtolower($code)]))->where('code', '[A-Za-z0-9]{8}')->name('scan');
});
