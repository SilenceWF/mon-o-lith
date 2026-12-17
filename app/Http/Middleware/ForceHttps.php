<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends plain-HTTP requests to the HTTPS address when FORCE_HTTPS=true.
 * Behind a TLS-terminating proxy, set TRUSTED_PROXIES so the app sees the original scheme.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.force_https') && ! $request->isSecure() && ! $request->is('up')) {
            $status = $request->isMethodSafe() ? 301 : 308;

            return redirect()->to('https://'.$request->getHttpHost().$request->getRequestUri(), $status);
        }

        return $next($request);
    }
}
