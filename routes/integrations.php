<?php

// Calls from the company's other apps. Outside the "web" group on purpose: no session, no cookies, no CSRF token; each call is
// signed (see App\Services\Alerts\Alerts). Loaded from bootstrap/app.php.

use App\Http\Controllers\AlertsIngestController;
use Illuminate\Support\Facades\Route;

Route::post('/integrations/alerts', AlertsIngestController::class)->middleware('throttle:60,1')->name('integrations.alerts');
