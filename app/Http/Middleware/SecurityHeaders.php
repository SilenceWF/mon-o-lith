<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers every page carries. A Content-Security-Policy is deliberately not set yet: the interface
 * uses Alpine's inline expressions, which need the CSP-safe build to run under a strict policy
 * (see docs/SECURITY_NOTES.md).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        if (! $response->headers->has('Referrer-Policy')) { // a page with a secret in its address (a visitor's ticket) sets a stricter one
            $response->headers->set('Referrer-Policy', 'same-origin');
        }
        // Nothing in the Hub needs the camera, microphone or location.
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
