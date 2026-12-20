<?php

// Wall displays (digital signage). Loaded at the end of routes/web.php. Needs no sign-in: the signed link carries the screen's
// secret (see App\Models\Screen::displayUrl()).

use App\Livewire\Screens\Show;
use Illuminate\Support\Facades\Route;

Route::livewire('/screen/{screen}', Show::class)->middleware(['throttle:120,1', 'signed'])->name('screens.show');
