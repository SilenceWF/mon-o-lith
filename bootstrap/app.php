<?php

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\LogoutInactive;
use App\Http\Middleware\OpenPublicDemo;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], base_path('routes/integrations.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ForceHttps::class);
        $middleware->web(prepend: [OpenPublicDemo::class], append: [SecurityHeaders::class, LogoutInactive::class, SetLocale::class, EnsureInstalled::class]);
        // The Hub is open: visitors see the launcher. Pages that need an account send them to the sign-in page.
        // The buttons on a push notification are authorised by their signed link (a service worker has no CSRF token).
        $middleware->validateCsrfTokens(except: ['push/act']);
        $middleware->redirectGuestsTo(fn () => route('login'));
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : explode(',', $proxies));
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
