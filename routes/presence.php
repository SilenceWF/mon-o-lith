<?php

// "Where I work": voluntary office / remote / away, said by each person. Loaded at the end of routes/web.php.

use App\Livewire\Presence\Plan;
use Illuminate\Support\Facades\Route;

Route::livewire('/presence', Plan::class)->middleware(['auth', 'can:presence.use'])->name('presence.index');
