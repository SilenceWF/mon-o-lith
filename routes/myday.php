<?php

// "My day": one list of my meetings, visitors, reminders and to-dos. Loaded at the end of routes/web.php.

use App\Livewire\MyDay\Show;
use Illuminate\Support\Facades\Route;

Route::livewire('/my-day', Show::class)->middleware('auth')->name('myday');
