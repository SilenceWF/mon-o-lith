<?php

namespace App\Support;

use Illuminate\Support\Facades\URL;

class Urls
{
    /**
     * Every link the Hub builds (e-mail buttons, redirects) uses the configured APP_URL, not whatever Host
     * header a request claims: otherwise a crafted request could make the Hub send a genuine-looking
     * e-mail that links to someone else's server. Skipped in local development and tests, where the
     * address varies by port.
     */
    public static function pinIfNeeded(): void
    {
        if (filled(config('app.url')) && ! app()->environment('local', 'testing')) {
            self::pin((string) config('app.url'));
        }
    }

    public static function pin(string $url): void
    {
        URL::forceRootUrl(rtrim($url, '/'));
        // forceRootUrl keeps the request's scheme; the configured address decides that too.
        if (in_array($scheme = parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            URL::forceScheme($scheme);
        }
    }
}
