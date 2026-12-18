<?php

// Planner: personal to-dos and reminders. Loaded at the end of routes/web.php (inside the "web" group).

use App\Livewire\Planner\Reminders;
use App\Livewire\Planner\Todos;
use Illuminate\Support\Facades\Route;

Route::prefix('planner')->name('planner.')->middleware(['auth', 'can:planner.use'])->group(function () {
    Route::livewire('/todos', Todos::class)->name('todos');
    Route::livewire('/reminders', Reminders::class)->name('reminders');
});
