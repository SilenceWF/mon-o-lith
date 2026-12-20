<?php

// Colleagues (who works here). Loaded at the end of routes/web.php. The page checks its own permission.

use App\Livewire\People\Index;
use Illuminate\Support\Facades\Route;

Route::livewire('/people', Index::class)->middleware('auth')->name('people.index');
