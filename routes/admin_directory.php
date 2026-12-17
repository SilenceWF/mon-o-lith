<?php

// People, departments, roles and launcher tiles. Loaded inside the `admin` group (see routes/web.php):
// prefix "admin", names "admin.*", signed-in only.

use App\Http\Controllers\Admin\UserFilesController;
use App\Livewire\Admin\Apps;
use App\Livewire\Admin\Departments;
use App\Livewire\Admin\Roles;
use App\Livewire\Admin\UserImport;
use App\Livewire\Admin\Users;
use Illuminate\Support\Facades\Route;

Route::livewire('/users', Users::class)->middleware('can:users.view')->name('users');
Route::livewire('/users/import', UserImport::class)->middleware('can:users.manage')->name('users.import');
Route::get('/users/import/template', [UserFilesController::class, 'template'])->middleware('can:users.manage')->name('users.import.template');
Route::get('/users/export.xlsx', [UserFilesController::class, 'export'])->middleware('can:users.view')->name('users.export');
Route::livewire('/departments', Departments::class)->middleware('can:departments.manage')->name('departments');
Route::livewire('/roles', Roles::class)->middleware('can:roles.manage')->name('roles');
Route::livewire('/apps', Apps::class)->middleware('can:apps.manage')->name('apps');
