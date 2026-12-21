<?php

namespace App\Http\Controllers;

use App\Services\Health\SchedulerHealth;
use App\Support\Version;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * For IT's monitoring: one address that says whether the Hub works. Needs the token from HEALTH_TOKEN (404 without one, so it
 * does not exist unless asked for). Shows no personal data.
 */
class HealthController extends Controller
{
    public function __invoke(Request $request, SchedulerHealth $scheduler): JsonResponse
    {
        $token = (string) config('portal.health.token');
        $given = (string) ($request->bearerToken() ?? $request->query('token', ''));
        abort_if($token === '', 404);
        abort_unless(hash_equals($token, $given), 401);

        try {
            DB::select('select 1');
            $database = true;
        } catch (Throwable) {
            $database = false;
        }
        $overall = $database ? $scheduler->overall() : 'down';
        $tasks = collect($scheduler->tasks());

        return response()->json([
            'status' => $overall,
            'database' => $database ? 'ok' : 'down',
            'scheduler' => ['status' => $scheduler->status(), 'last_heartbeat' => $scheduler->lastBeat()?->toIso8601String()],
            'late' => $tasks->whereIn('state', ['late', 'never'])->pluck('task')->values(),
            'failed' => $tasks->where('state', 'failed')->pluck('task')->values(),
            'version' => Version::current(),
            'time' => now()->toIso8601String(),
        ], $overall === 'down' || $overall === 'never' && $request->boolean('strict') ? 503 : 200, ['Cache-Control' => 'no-store']);
    }
}
