<?php

// New-starter checklists. Loaded at the end of routes/web.php; the components check who may see what.

use App\Livewire\Onboarding\Index;
use App\Livewire\Onboarding\Show;
use Illuminate\Support\Facades\Route;

Route::prefix('onboarding')->name('onboarding.')->middleware('auth')->group(function () {
    Route::livewire('/', Index::class)->name('index');
    Route::livewire('/{onboarding}', Show::class)->whereNumber('onboarding')->name('show');
});
