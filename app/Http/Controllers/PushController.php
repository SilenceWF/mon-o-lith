<?php

namespace App\Http\Controllers;

use App\Models\Reminder;
use App\Models\User;
use App\Services\Planner\Reminders;
use App\Services\Push\Push;
use App\Services\Rooms\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

    /**
     * A button on a notification was pressed ("Snooze 1 h", "Done"). Needs no session: the link is signed, names the person and
     * the reminder, expires, and works once. Nothing else can be done with it.
     */
    public function act(Request $request): JsonResponse
    {
        $data = $request->validate(['u' => ['required', 'integer'], 'r' => ['required', 'integer'], 'do' => ['required', 'in:snooze,done'], 'n' => ['required', 'string', 'max:40']]);
        $user = User::where('is_active', true)->find($data['u']);
        $reminder = $user ? Reminder::of($user)->whereNull('repeat')->find($data['r']) : null;
        if (! $user || ! $reminder) {
            return response()->json(['message' => __('planner.push.gone')], 404);
        }
        app()->setLocale($user->preferredLocale());
        if (! Cache::add('push-act:'.$data['n'], 1, now()->addDays(3))) {
            return response()->json(['message' => __('planner.push.already')]);
        }

        if ($data['do'] === 'done') {
            $reminder->delete();

            return response()->json(['message' => __('planner.push.done_message')]);
        }
        $at = app(Reminders::class)->snooze($reminder);

        return response()->json(['message' => __('planner.push.snoozed', ['time' => Zone::local($at)->format('H:i')])]);
    }

    /** "Send me a test": proves the whole way from the server to this device works. */
    public function test(Request $request, Push $push): JsonResponse
    {
        abort_unless($push->available(), 404);
        $sent = $push->send($request->user(), ['title' => __('ui.push.test_title'), 'body' => __('ui.push.test_body'), 'url' => '/', 'tag' => 'test']);

        return response()->json(['sent' => $sent]);
    }
}
