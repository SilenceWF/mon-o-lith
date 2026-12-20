<?php

namespace App\Http\Controllers;

use App\Packs\PackLoader;
use App\Support\PwaIcon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** What a phone needs to install the Hub like an app: the manifest, its icons, and the page shown when there is no connection. */
class PwaController extends Controller
{
    public function manifest(PwaIcon $icons): JsonResponse
    {
        $name = setting('company.hub_name') ? loc(setting('company.hub_name')) : (string) setting('company.name', config('app.product'));
        $company = (string) setting('company.name', $name);
        $colors = PackLoader::normaliseColors((array) setting('branding.colors', []));
        $v = $icons->version();

        $manifest = [
            'id' => '/',
            'name' => $name,
            'short_name' => Str::limit($company ?: $name, 12, ''),
            'description' => __('ui.home.lead'),
            'lang' => app()->getLocale(),
            'start_url' => '/?source=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => $colors['light']['canvas'] ?? '#faf8f6',
            'theme_color' => $colors['light']['header'] ?? '#3a1838',
            'icons' => ! $icons->available() ? [] : [
                ['src' => "/pwa/icon-192.png?v=$v", 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => "/pwa/icon-512.png?v=$v", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => "/pwa/icon-maskable-512.png?v=$v", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => __('rooms.title'), 'url' => '/rooms', 'icons' => [['src' => "/pwa/icon-192.png?v=$v", 'sizes' => '192x192', 'type' => 'image/png']]],
                ['name' => __('planner.title'), 'url' => '/planner/todos', 'icons' => [['src' => "/pwa/icon-192.png?v=$v", 'sizes' => '192x192', 'type' => 'image/png']]],
                ['name' => __('boards.title'), 'url' => '/boards', 'icons' => [['src' => "/pwa/icon-192.png?v=$v", 'sizes' => '192x192', 'type' => 'image/png']]],
            ],
        ];

        return response()->json($manifest, 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** /pwa/icon-192.png, icon-maskable-512.png, apple-touch-icon-180.png, badge-96.png */
    public function icon(PwaIcon $icons, string $name, int $size): BinaryFileResponse
    {
        $kind = ['icon' => 'any', 'icon-maskable' => 'maskable', 'apple-touch-icon' => 'apple', 'badge' => 'badge'][$name] ?? null;
        abort_unless($kind && in_array($size, PwaIcon::SIZES, true) && $icons->available(), 404);

        return response()->file($icons->file($kind, $size), ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** Shown by the service worker when a page cannot be fetched. Plain and self-contained: it has to work with nothing else loaded. */
    public function offline(PwaIcon $icons): Response
    {
        return response()->view('pwa.offline', ['brand' => $icons->brand()])->header('Cache-Control', 'public, max-age=3600');
    }
}
