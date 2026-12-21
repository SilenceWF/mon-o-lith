<?php

// Microsoft 365 directory sync, company settings and the audit trail. Loaded inside the `admin` group
// (see routes/web.php): prefix "admin", names "admin.*", signed-in only.

use App\Http\Controllers\AuditReportController;
use App\Http\Controllers\BackupDownloadController;
use App\Livewire\Admin\Announcements;
use App\Livewire\Admin\Audit;
use App\Livewire\Admin\Backups;
use App\Livewire\Admin\Entra;
use App\Livewire\Admin\Health;
use App\Livewire\Admin\OnboardingTemplates;
use App\Livewire\Admin\Privacy;
use App\Livewire\Admin\Screens;
use App\Livewire\Admin\Settings;
use Illuminate\Support\Facades\Route;

Route::livewire('/directory', Entra::class)->middleware('can:directory.sync')->name('entra');
Route::livewire('/announcements', Announcements::class)->middleware('can:announcements.manage')->name('announcements');
Route::livewire('/onboarding', OnboardingTemplates::class)->middleware('can:onboarding.manage')->name('onboarding');
Route::livewire('/privacy', Privacy::class)->middleware('can:settings.manage')->name('privacy');
Route::livewire('/backups', Backups::class)->middleware('can:settings.manage')->name('backups');
Route::get('/backups/{name}', BackupDownloadController::class)->middleware(['can:settings.manage', 'throttle:20,1'])->where('name', '[A-Za-z0-9._-]+')->name('backups.download');
Route::livewire('/health', Health::class)->middleware('can:settings.manage')->name('health');
Route::livewire('/screens', Screens::class)->middleware('can:settings.manage')->name('screens');
Route::livewire('/settings', Settings::class)->middleware('can:settings.manage')->name('settings');
Route::livewire('/audit', Audit::class)->middleware('can:audit.view')->name('audit');
Route::get('/audit/report', [AuditReportController::class, 'report'])->middleware(['can:audit.view', 'throttle:20,1'])->name('audit.report');
Route::get('/audit/access', [AuditReportController::class, 'access'])->middleware(['can:audit.view', 'throttle:20,1'])->name('audit.access');
Route::get('/audit/access.csv', [AuditReportController::class, 'accessCsv'])->middleware(['can:audit.view', 'throttle:20,1'])->name('audit.access.csv');
