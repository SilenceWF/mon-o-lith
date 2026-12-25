<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\SetupController;
use App\Livewire\Home;
use App\Livewire\NotificationSettings;
use Illuminate\Support\Facades\Route;

Route::get('/brand/logo', [BrandController::class, 'logo'])->name('brand.logo');
Route::get('/brand/logo-dark', [BrandController::class, 'logoDark'])->name('brand.logo_dark');
Route::get('/brand/favicon', [BrandController::class, 'favicon'])->name('brand.favicon');
Route::post('/locale', [AuthController::class, 'locale'])->name('locale');
Route::post('/theme', [AuthController::class, 'theme'])->name('theme');

// The bar on a public demo (HUB_DEMO_PUBLIC; both answer 404 anywhere else).
Route::post('/demo/become', [DemoController::class, 'become'])->middleware('throttle:60,1')->name('demo.become');
Route::post('/demo/restart', [DemoController::class, 'restart'])->middleware('throttle:10,1')->name('demo.restart');

// First run: no company pack installed yet.
Route::get('/setup', [SetupController::class, 'show'])->name('setup');
Route::post('/setup', [SetupController::class, 'install'])->name('setup.install');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/auth/microsoft', [AuthController::class, 'redirectToMicrosoft'])->name('auth.microsoft');
    Route::get('/auth/microsoft/callback', [AuthController::class, 'microsoftCallback']);
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// The launcher is open to visitors; it shows each person only the tiles they may see.
Route::livewire('/', Home::class)->name('home');

// Administration: every page checks its own permission; the section tabs only list what this person may open.
Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::livewire('/', App\Livewire\Admin\Home::class)->name('home');
    require __DIR__.'/admin_directory.php';
    require __DIR__.'/admin_system.php';
});

// Background pictures (stage).
require __DIR__.'/appearance.php';

// Meeting rooms module.
require __DIR__.'/rooms.php';

// Personal planner (to-dos, reminders).
require __DIR__.'/planner.php';

// "Where I work" (voluntary office / remote / away).
require __DIR__.'/presence.php';

// New-starter checklists.
require __DIR__.'/onboarding.php';

// Equipment and vehicles.
require __DIR__.'/assets.php';

// Boards (whiteboards).
require __DIR__.'/boards.php';

// Installable app and push notifications.
require __DIR__.'/pwa.php';

// Quick actions in the ⌘K box.
require __DIR__.'/palette.php';

// Wall displays.
require __DIR__.'/screens.php';

// Visitors at the front desk.
require __DIR__.'/visitors.php';

// Colleagues.
require __DIR__.'/people.php';

// My day.
require __DIR__.'/myday.php';

// Privacy notice and my data.
require __DIR__.'/privacy.php';

// The visitor's ticket.
require __DIR__.'/visitor_ticket.php';

// What the Hub tells a person, and how (bell, phone, email).
Route::livewire('/notifications/settings', NotificationSettings::class)->middleware('auth')->name('notifications.settings');
