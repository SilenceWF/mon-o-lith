<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Services\Boards\BoardAccess;
use App\Services\Boards\BoardSocial;
use App\Services\Boards\BoardSync;
use App\Services\Boards\ImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * What the board canvas talks to: "what changed since revision N", "save these changes", and pictures. Everything is
 * checked on every call (a person can lose access, or the board can be archived, while it is open).
 */
class BoardSyncController extends Controller
{
    public function __construct(private BoardAccess $access, private BoardSync $sync, private BoardSocial $social) {}

    /** GET: what changed after `since`, who else is here, and what this person may do now. */
    public function changes(Request $request, Board $board): JsonResponse
    {
        $user = $request->user();
        $level = $this->level($request, $board);
        $input = $request->validate(['since' => ['required', 'integer', 'min:0'], 'x' => ['nullable', 'numeric'], 'y' => ['nullable', 'numeric']]);

        $this->sync->touch($board, $user, isset($input['x']) ? (float) $input['x'] : null, isset($input['y']) ? (float) $input['y'] : null);
        $this->sync->markRead($board, $user, $board->rev);

        return response()->json(
            $this->sync->changes($board, (int) $input['since']) + $this->state($board, $level, $board->rev)
            + ['people' => $this->sync->others($board, $user), 'social' => $this->social->hash($board), 'lasers' => $this->social->lasers($board, $user)]
        );
    }

    /** POST: save a batch of changes; answers with what other people changed meanwhile. */
    public function save(Request $request, Board $board): JsonResponse
    {
        $user = $request->user();
        $level = $this->level($request, $board);
        abort_unless($this->access->canEdit($user, $board), 403);

        $input = $request->validate([
            'since' => ['required', 'integer', 'min:0'],
            'ops' => ['required', 'array', 'max:'.BoardSync::MAX_OPS],
        ]);

        $result = $this->sync->push($board, $user, $input['ops']);
        $board->refresh();
        $this->sync->markRead($board, $user, $board->rev);

        // Other people's changes in between (not ours: the browser already has those).
        // The revision to carry on from is ours when we changed something (anything newer comes with the next poll), else the latest.
        $others = $this->sync->changes($board, (int) $input['since'], $result['applied'] > 0 ? $result['rev'] : null);

        return response()->json($others + $this->state($board, $level, $result['applied'] > 0 ? $result['rev'] : $board->rev) + ['applied' => $result['applied'], 'rejected' => $result['rejected'], 'people' => $this->sync->others($board, $user)]);
    }

    /** POST: one picture for the board. */
    public function upload(Request $request, Board $board, ImageStore $images): JsonResponse
    {
        $this->level($request, $board);
        abort_unless($this->access->canEdit($request->user(), $board), 403);

        $validator = Validator::make($request->all(), ['image' => ['required', 'file']]);
        if ($validator->fails()) {
            return response()->json(['message' => __('boards.image.invalid')], 422);
        }

        try {
            $stored = $images->store($board, $request->file('image'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($stored + ['url' => route('boards.image', [$board, $stored['file']], false)]);
    }

    /** GET: a picture, only for people who may open the board. */
    public function image(Request $request, Board $board, string $file): BinaryFileResponse
    {
        $this->level($request, $board);
        $path = ImageStore::path($board, $file);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="board-image.webp"',
        ]);
    }

    /** A board somebody may not open is "not found", so its existence is not given away. */
    private function level(Request $request, Board $board): int
    {
        $level = $this->access->level($request->user(), $board);
        abort_if($level < BoardAccess::VIEW, 404);

        return $level;
    }

    private function state(Board $board, int $level, int $rev): array
    {
        return [
            'rev' => $rev,
            'canEdit' => ! $board->isArchived() && $level >= BoardAccess::EDIT,
            'archived' => $board->isArchived(),
            'title' => $board->title,
        ];
    }
}
