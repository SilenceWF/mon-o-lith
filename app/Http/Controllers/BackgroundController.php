<?php

namespace App\Http\Controllers;

use App\Support\Backgrounds;
use Illuminate\Http\Request;

/** Serves background pictures: the company's (public, they are not secret) and a person's own (private). */
class BackgroundController extends Controller
{
    /** A picture the installed pack ships. Only files on the pack's list are served. */
    public function pack(Request $request, Backgrounds $backgrounds, string $file)
    {
        $path = $backgrounds->packPath($file);
        abort_unless($path, 404);

        return $this->serve($request, $path, 'public');
    }

    /** The signed-in person's own uploaded picture. Nobody else can fetch it. */
    public function mine(Request $request)
    {
        $path = Backgrounds::uploadPath($request->user()->id);
        abort_unless(is_file($path), 404);

        return $this->serve($request, $path, 'private');
    }

    private function serve(Request $request, string $path, string $visibility)
    {
        $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => abort(404),
        };

        $response = response()->file($path, [
            'Content-Type' => $type,
            // Even if an SVG slipped through, nothing in it can run or load.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // Laravel's file responses are "public" unless told otherwise, so this must be explicit: a person's own
        // picture must never be stored by a shared cache. The address carries ?v=<mtime>, so a changed picture
        // is a new address and can be kept for a year.
        $visibility === 'private' ? $response->setPrivate() : $response->setPublic();
        $response->setMaxAge(31536000);
        $response->headers->addCacheControlDirective('immutable');
        $response->setEtag(md5(filemtime($path).'-'.filesize($path)));
        $response->isNotModified($request);

        return $response;
    }
}
