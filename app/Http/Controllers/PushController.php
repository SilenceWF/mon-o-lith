<?php

namespace App\Http\Controllers;

use App\Services\Push\Push;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The browser asking to be (or no longer be) told about notifications on this device. */
class PushController extends Controller
{
    public function subscribe(Request $request, Push $push): JsonResponse
    {
        abort_unless($push->available(), 404);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
            'contentEncoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
        ]);
        if (! $push->acceptsEndpoint($data['endpoint'])) {
            return response()->json(['message' => __('ui.push.bad_endpoint')], 422);
        }

        $push->subscribe($request->user(), $data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], $data['contentEncoding'] ?? null, $request->userAgent());

        return response()->json(['subscribed' => true]);
    }

    public function unsubscribe(Request $request, Push $push): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        $push->unsubscribe($request->user(), $data['endpoint']);

        return response()->json(['subscribed' => false]);
    }

    /** "Send me a test": proves the whole way from the server to this device works. */
    public function test(Request $request, Push $push): JsonResponse
    {
        abort_unless($push->available(), 404);
        $sent = $push->send($request->user(), ['title' => __('ui.push.test_title'), 'body' => __('ui.push.test_body'), 'url' => '/', 'tag' => 'test']);

        return response()->json(['sent' => $sent]);
    }
}
