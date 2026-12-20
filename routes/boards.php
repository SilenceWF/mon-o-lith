<?php

// Boards: whiteboards for one person, a department or everyone. Loaded at the end of routes/web.php (inside the "web" group).

use App\Http\Controllers\BoardSyncController;
use App\Livewire\Boards\Index;
use App\Livewire\Boards\Show;
use Illuminate\Support\Facades\Route;

Route::prefix('boards')->name('boards.')->middleware(['auth', 'can:boards.view'])->group(function () {
    Route::livewire('/', Index::class)->name('index');
    Route::livewire('/{board}', Show::class)->name('show')->whereNumber('board');

    // JSON used by the canvas: what changed, save changes, pictures.
    Route::get('/{board}/changes', [BoardSyncController::class, 'changes'])->name('changes')->whereNumber('board')->middleware('throttle:300,1');
    Route::post('/{board}/changes', [BoardSyncController::class, 'save'])->name('save')->whereNumber('board')->middleware('throttle:300,1');
    Route::post('/{board}/images', [BoardSyncController::class, 'upload'])->name('upload')->whereNumber('board')->middleware('throttle:30,1');
    Route::get('/{board}/images/{file}', [BoardSyncController::class, 'image'])->name('image')->whereNumber('board')->where('file', '[a-z0-9]{8,40}');
});
