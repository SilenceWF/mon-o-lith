<?php

namespace App\Http\Controllers;

use App\Services\QuickActions\QuickActions;
use App\Services\Search\Search;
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

    /** Find colleagues, rooms, equipment, boards, visitors and the person's own to-dos for what was typed. */
    public function search(Request $request, Search $search): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $found = $search->find($request->user(), (string) ($data['q'] ?? ''));

        return response()->json(['results' => array_map(fn (array $r) => [
            'label' => $r['label'], 'hint' => $r['hint'], 'url' => $r['url'], 'internal' => true, 'svg' => icon_svg($r['icon'], 'size-5'), 'group' => $r['group'],
        ], $found)]);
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
