<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Models\BoardComment;
use App\Services\Boards\BoardAccess;
use App\Services\Boards\BoardSocial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments, dot voting and the laser pointer of a board. Who may do what is BoardSocial's call (anyone who may see the board
 * may take part; only editors run a vote); every answer is "the state of things now", so the browser never has to guess.
 */
class BoardSocialController extends Controller
{
    public function __construct(private BoardSocial $social) {}

    public function state(Request $request, Board $board): JsonResponse
    {
        return $this->answer($request, $board);
    }

    public function comment(Request $request, Board $board): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.BoardSocial::MAX_BODY], 'x' => ['nullable', 'numeric'], 'y' => ['nullable', 'numeric'], 'parent' => ['nullable', 'integer']]);
        $this->social->comment($board, $request->user(), $data);

        return $this->answer($request, $board);
    }

    public function updateComment(Request $request, Board $board, BoardComment $comment): JsonResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:'.BoardSocial::MAX_BODY], 'resolved' => ['nullable', 'boolean']]);
        if (array_key_exists('resolved', $data) && $data['resolved'] !== null) {
            $this->social->resolve($board, $request->user(), $comment, (bool) $data['resolved']);
        }
        if (isset($data['body'])) {
            $this->social->editComment($board, $request->user(), $comment, $data['body']);
        }

        return $this->answer($request, $board);
    }

    public function deleteComment(Request $request, Board $board, BoardComment $comment): JsonResponse
    {
        $this->social->deleteComment($board, $request->user(), $comment);

        return $this->answer($request, $board);
    }

    public function vote(Request $request, Board $board): JsonResponse
    {
        $data = $request->validate(['eid' => ['required', 'string', 'max:40'], 'delta' => ['required', 'integer', 'in:-1,1']]);
        $this->social->vote($board, $request->user(), $data['eid'], (int) $data['delta']);

        return $this->answer($request, $board->fresh());
    }

    public function session(Request $request, Board $board): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'string', 'in:open,close,clear'], 'per' => ['nullable', 'integer', 'min:1', 'max:20']]);
        $board = $this->social->session($board, $request->user(), $data['action'], $data['per'] ?? null);

        return $this->answer($request, $board);
    }

    /** POST: where I am pointing (nothing: I stopped); answers with where the others are pointing. */
    public function laser(Request $request, Board $board): JsonResponse
    {
        abort_unless(app(BoardAccess::class)->canView($request->user(), $board), 404);
        $data = $request->validate(['x' => ['nullable', 'numeric'], 'y' => ['nullable', 'numeric']]);
        // No coordinates at all: just asking. Coordinates that are null: I stopped pointing.
        if ($request->has('x') || $request->has('y')) {
            $this->social->laser($board, $request->user(), isset($data['x']) ? (float) $data['x'] : null, isset($data['y']) ? (float) $data['y'] : null);
        }

        return response()->json(['lasers' => $this->social->lasers($board, $request->user())]);
    }

    private function answer(Request $request, Board $board): JsonResponse
    {
        abort_unless(app(BoardAccess::class)->canView($request->user(), $board), 404);

        return response()->json($this->social->state($board, $request->user()));
    }
}
