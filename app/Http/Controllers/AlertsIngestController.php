<?php

namespace App\Http\Controllers;

use App\Services\Alerts\Alerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * POST /integrations/alerts: a connected app says what waits for whom. No session and no CSRF token: the call proves who it is from
 * with its signature (Alerts::signature()). The format is in docs/INTEGRATIONS.md.
 */
class AlertsIngestController extends Controller
{
    public const MAX_BYTES = 2_000_000;

    public function __invoke(Request $request, Alerts $alerts): JsonResponse
    {
        $body = (string) $request->getContent();
        if (strlen($body) > self::MAX_BYTES) {
            return response()->json(['error' => 'too_large'], 413);
        }
        $app = $alerts->authenticate($request->header('X-Hub-App'), $request->header('X-Hub-Timestamp'), $request->header('X-Hub-Signature'), $body);
        if (! $app) {
            return response()->json(['error' => 'unauthorised'], 401);
        }
        $data = json_decode($body, true);
        if (! is_array($data)) {
            return response()->json(['error' => 'invalid', 'errors' => ['body' => ['Send a JSON object.']]], 422);
        }

        $validator = Validator::make($data, [
            'mode' => 'required|in:replace,merge',
            'alerts' => 'present|array|max:'.Alerts::MAX_PER_CALL,
            'alerts.*.email' => 'required|string|max:190',
            'alerts.*.reference' => ['required', 'string', 'regex:/^[A-Za-z0-9._:-]{1,80}$/'],
            'alerts.*.title' => ['required', function (string $attribute, mixed $value, \Closure $fail) {
                $texts = is_array($value) ? $value : [$value];
                if (! collect($texts)->every(fn ($t) => is_string($t) && mb_strlen($t) <= 160) || collect($texts)->every(fn ($t) => trim((string) $t) === '')) {
                    $fail("The $attribute must be a text of up to 160 characters, or one per language.");
                }
            }],
            'alerts.*.url' => ['nullable', 'string', 'max:500', 'regex:~^https?://[^\s<>"\']+$~i'],
            'alerts.*.due_on' => 'nullable|date_format:Y-m-d',
            'remove' => 'sometimes|array|max:'.Alerts::MAX_PER_CALL,
            'remove.*.email' => 'required|string|max:190',
            'remove.*.reference' => 'required|string|max:80',
        ]);
        if ($validator->fails()) {
            return response()->json(['error' => 'invalid', 'errors' => $validator->errors()->toArray()], 422);
        }

        return response()->json(['ok' => true, 'app' => $app->key] + $alerts->receive($app, $data));
    }
}
