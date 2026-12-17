<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

Route::get('/brand/logo', [BrandController::class, 'logo'])->name('brand.logo');
Route::get('/brand/favicon', [BrandController::class, 'favicon'])->name('brand.favicon');
Route::post('/locale', [AuthController::class, 'locale'])->name('locale');
Route::post('/theme', [AuthController::class, 'theme'])->name('theme');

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
Route::view('/', 'home')->name('home');
