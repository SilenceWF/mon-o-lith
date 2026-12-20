<?php

namespace App\Http\Controllers;

use App\Services\QuickActions\QuickActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** The ⌘K box asking what a typed line would do, and doing it. See App\Services\QuickActions\QuickActions. */
class PaletteController extends Controller
{
    public function actions(Request $request, QuickActions $quick): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:300']]);

        $actions = array_map(fn (array $a) => $a + ['svg' => icon_svg($a['icon'], 'size-5')], $quick->suggest($request->user(), (string) ($data['q'] ?? '')));

        return response()->json(['actions' => $actions]);
    }

    public function run(Request $request, QuickActions $quick): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:300'], 'id' => ['required', 'string', 'max:40']]);
        try {
            return response()->json($quick->run($request->user(), $data['q'], $data['id']));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
