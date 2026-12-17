<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A person who was deactivated (a leaver, a disabled Microsoft 365 account) is signed out on their next
 * request, whatever session or "remember me" cookie they still hold.
 */
class LogoutInactive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::logout(); // also renews the remember token, so the cookie stops working
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Livewire and other XHR calls get "sign in again" (the page opens the sign-in sheet).
            abort_if($request->header('X-Livewire') !== null || $request->expectsJson(), 401);

            return redirect()->route('home');
        }

        return $next($request);
    }
}
