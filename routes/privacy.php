<?php

// Privacy: the notice everybody can read, a person's own data, and the administration's tools. Loaded at the end of routes/web.php.

use App\Http\Controllers\PrivacyController;
use Illuminate\Support\Facades\Route;

Route::get('/privacy', [PrivacyController::class, 'notice'])->name('privacy');
Route::get('/me/data', [PrivacyController::class, 'mine'])->middleware(['auth', 'throttle:6,60'])->name('privacy.mine');
Route::get('/admin/privacy/export/{user}', [PrivacyController::class, 'person'])->middleware(['auth', 'can:settings.manage', 'throttle:30,1'])->whereNumber('user')->name('admin.privacy.export');
