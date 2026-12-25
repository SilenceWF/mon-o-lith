<?php

namespace App\Http\Middleware;

use App\Support\PublicDemo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only does something on a public demo. Runs before the session starts, because the session lives in the visitor's own copy.
 * The cookie holds a random name and nothing else. It is set here, outside the encryption, so it is read as it was written.
 */
class OpenPublicDemo
{
    /** What a visitor from the internet has no business doing, even in a company of their own. */
    private const CLOSED = ['setup', 'push/*', 'auth/microsoft*', 'admin/backups*', 'boards/*/images', 'livewire*/upload-file', 'livewire*/preview-file/*', 'storage/*', 'health'];

    public function __construct(private PublicDemo $demo) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! PublicDemo::on()) {
            return $next($request);
        }

        $id = $request->cookies->get(PublicDemo::COOKIE);
        $id = is_string($id) && $this->demo->has($id) ? $id : null;
        $isNew = false;

        if ($id === null && $this->isAPage($request)) {
            if (! $this->demo->modelIsFresh()) {
                $this->demo->build();

                // Building has filled this request with another company's settings: start again with a clean one.
                return $this->mark(redirect($request->getRequestUri()));
            }
            if (! $this->demo->mayCreate($request->ip())) {
                return $this->mark(response()->view('demo.full', status: 429));
            }
            $id = $this->demo->create();
            $isNew = true;
        }

        if ($id !== null) {
            $this->demo->open($id);
            $request->attributes->set(PublicDemo::COOKIE, $id); // the encryption after this throws the cookie away
        } elseif (! $this->demo->openModel()) {
            return $this->mark(response('', 503, ['Retry-After' => '5']));
        } elseif (! $request->isMethodSafe()) {
            // The copy this page belonged to is gone. Livewire offers to load the page again; a form goes to the first page.
            return $this->mark($request->expectsJson() || $request->hasHeader('X-Livewire') ? response('', 419) : redirect('/', 303));
        }

        $closed = $request->is(...self::CLOSED) && ! ($request->is('boards/*') && $request->isMethodSafe());
        $response = $closed ? $this->closed($request, $next) : $next($request);

        if ($isNew) {
            $response->headers->setCookie(Cookie::create(PublicDemo::COOKIE, $id, 0, '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));
        }

        return $this->mark($response);
    }

    private function closed(Request $request, Closure $next): Response
    {
        app()->setLocale((string) config('portal.demo.locale'));

        return $request->expectsJson() || ! $request->isMethodSafe()
            ? response()->json(['message' => __('demo.closed')], 403)
            : response()->view('demo.closed', status: 403);
    }

    /** A person opening a page, not a picture, an icon, a script or a robot that only looks. */
    private function isAPage(Request $request): bool
    {
        return $request->isMethod('GET')
            && str_contains((string) $request->headers->get('Accept'), 'text/html')
            && ! $request->is('up', 'brand/*', 'pwa/*', 'offline', ...self::CLOSED);
    }

    /** Search engines would list somebody's made-up company. */
    private function mark(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
