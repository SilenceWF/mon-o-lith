<?php

namespace App\Services\Boards;

use App\Models\Board;
use App\Models\BoardComment;
use App\Models\BoardElement;
use App\Models\User;
use App\Notifications\BoardCommented;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Working together on a board beyond editing it: comments pinned to the canvas, dot voting, and a laser pointer.
 * Anyone who may see the board may comment, vote (while a vote is open) and point; only people who may edit it start or end
 * a vote. A frozen (archived) board takes none of these. Who may do what is decided here, so every endpoint asks the same questions.
 */
class BoardSocial
{
    public const MAX_COMMENTS = 500;

    public const MAX_BODY = 1000;

    public const MAX_REPLIES = 100;

    /** Elements a dot can be put on. */
    public const VOTABLE = ['sticky', 'text', 'shape', 'image'];

    /** A laser point not refreshed within this many seconds is gone. */
    public const LASER_SECONDS = 3;

    public function __construct(private BoardAccess $access) {}

    // ── What the browser shows ────────────────────────────────────────────────────────────────

    /** A short fingerprint of comments and votes: the poll carries it, and the browser asks for the details only when it changed. */
    public function hash(Board $board): string
    {
        $c = DB::table('board_comments')->where('board_id', $board->id)->selectRaw('count(*) as n, max(updated_at) as t, max(id) as m, count(resolved_at) as r')->first();
        $v = DB::table('board_votes')->where('board_id', $board->id)->selectRaw('count(*) as n, sum(dots) as d, max(updated_at) as t')->first();

        return substr(md5(implode('|', [(int) $board->votes_open, (int) $board->votes_per, $c->n, $c->t, $c->m, $c->r, $v->n, $v->d, $v->t])), 0, 12);
    }

    /** @return array{hash: string, comments: array<int, array>, votes: array{open: bool, per: int, left: int, mine: array<string, int>, totals: array<string, int>}} */
    public function state(Board $board, User $me): array
    {
        $roots = BoardComment::with(['author:id,name', 'replies.author:id,name'])->where('board_id', $board->id)->whereNull('parent_id')->orderBy('id')->get();
        $comments = $roots->map(fn (BoardComment $c) => $this->clientComment($c, $me, $board) + [
            'replies' => $c->replies->map(fn (BoardComment $r) => $this->clientComment($r, $me, $board))->all(),
        ])->all();

        $votes = DB::table('board_votes')->where('board_id', $board->id)->get(['eid', 'user_id', 'dots']);
        $totals = $votes->groupBy('eid')->map(fn ($rows) => (int) $rows->sum('dots'))->all();
        $mine = $votes->where('user_id', $me->id)->mapWithKeys(fn ($r) => [$r->eid => (int) $r->dots])->all();

        return [
            'hash' => $this->hash($board),
            'comments' => $comments,
            'votes' => ['open' => (bool) $board->votes_open, 'per' => (int) $board->votes_per, 'left' => max(0, (int) $board->votes_per - array_sum($mine)), 'mine' => $mine, 'totals' => $totals],
        ];
    }

    private function clientComment(BoardComment $c, User $me, Board $board): array
    {
        return [
            'id' => $c->id, 'x' => $c->x, 'y' => $c->y, 'body' => $c->body, 'at' => $c->created_at?->toIso8601String(),
            'by' => ['id' => $c->user_id, 'name' => $c->author?->name ?? '—', 'initials' => $this->initials($c->author?->name ?? '?'), 'color' => $c->user_id % 8],
            'mine' => $c->user_id === $me->id, 'resolved' => $c->resolved_at !== null,
            'canDelete' => $this->canDelete($me, $board, $c), 'canResolve' => $c->isRoot() && $this->canResolve($me, $board, $c),
        ];
    }

    // ── Comments ──────────────────────────────────────────────────────────────────────────────

    /**
     * @param  array{body: string, x?: float, y?: float, parent?: ?int}  $data
     *
     * @throws ValidationException
     */
    public function comment(Board $board, User $user, array $data): BoardComment
    {
        $this->mayJoin($board, $user);
        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '' || mb_strlen($body) > self::MAX_BODY) {
            throw ValidationException::withMessages(['body' => __('boards.comments.errors.body', ['max' => self::MAX_BODY])]);
        }

        $parent = null;
        if (! empty($data['parent'])) {
            $parent = BoardComment::where('board_id', $board->id)->whereNull('parent_id')->find($data['parent']);
            if (! $parent || $parent->replies()->count() >= self::MAX_REPLIES) {
                throw ValidationException::withMessages(['body' => __('boards.comments.errors.thread')]);
            }
        } elseif (BoardComment::where('board_id', $board->id)->whereNull('parent_id')->count() >= self::MAX_COMMENTS) {
            throw ValidationException::withMessages(['body' => __('boards.comments.errors.limit', ['max' => self::MAX_COMMENTS])]);
        }

        $comment = BoardComment::create([
            'board_id' => $board->id, 'parent_id' => $parent?->id, 'user_id' => $user->id, 'body' => $body,
            'x' => $parent ? $parent->x : $this->coordinate($data['x'] ?? 0), 'y' => $parent ? $parent->y : $this->coordinate($data['y'] ?? 0),
        ]);
        if ($parent && $parent->resolved_at) {
            $parent->update(['resolved_at' => null]); // an answer reopens the thread
        }
        $this->notify($board, $comment, $parent, $user);

        return $comment;
    }

    public function editComment(Board $board, User $user, BoardComment $comment, string $body): BoardComment
    {
        $this->mayJoin($board, $user);
        abort_unless($comment->board_id === $board->id && $comment->user_id === $user->id, 403);
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > self::MAX_BODY) {
            throw ValidationException::withMessages(['body' => __('boards.comments.errors.body', ['max' => self::MAX_BODY])]);
        }
        $comment->update(['body' => $body]);

        return $comment;
    }

    public function resolve(Board $board, User $user, BoardComment $comment, bool $resolved): BoardComment
    {
        $this->mayJoin($board, $user);
        abort_unless($comment->board_id === $board->id && $comment->isRoot() && $this->canResolve($user, $board, $comment), 403);
        $comment->update(['resolved_at' => $resolved ? now() : null]);

        return $comment;
    }

    public function deleteComment(Board $board, User $user, BoardComment $comment): void
    {
        $this->mayJoin($board, $user);
        abort_unless($comment->board_id === $board->id && $this->canDelete($user, $board, $comment), 403);
        $comment->delete(); // a thread takes its replies with it
    }

    public function canDelete(User $user, Board $board, BoardComment $comment): bool
    {
        return ! $board->isArchived() && ($comment->user_id === $user->id || $this->access->canEdit($user, $board));
    }

    public function canResolve(User $user, Board $board, BoardComment $comment): bool
    {
        return ! $board->isArchived() && ($comment->user_id === $user->id || $this->access->canEdit($user, $board));
    }

    /** The board's owner hears about comments, and so does whoever started the thread: at most one notice per board every 10 minutes each. */
    private function notify(Board $board, BoardComment $comment, ?BoardComment $parent, User $actor): void
    {
        $recipients = array_filter(array_unique([$board->owner_id, $parent?->user_id]), fn ($id) => $id && $id !== $actor->id);
        foreach (User::whereIn('id', $recipients)->where('is_active', true)->get() as $person) {
            if ($this->access->canView($person, $board) && Cache::add("board-comment-notice:{$board->id}:{$person->id}", 1, now()->addMinutes(10))) {
                $person->notify(new BoardCommented($board, $comment));
            }
        }
    }

    // ── Dot voting ────────────────────────────────────────────────────────────────────────────

    /**
     * Put a dot on a note (+1) or take one back (-1), within the person's budget while a vote is open.
     *
     * @throws ValidationException
     */
    public function vote(Board $board, User $user, string $eid, int $delta): void
    {
        $this->mayJoin($board, $user);
        if (! $board->votes_open) {
            throw ValidationException::withMessages(['vote' => __('boards.votes.errors.closed')]);
        }
        if (! BoardElement::where('board_id', $board->id)->where('eid', $eid)->live()->whereIn('type', self::VOTABLE)->exists()) {
            throw ValidationException::withMessages(['vote' => __('boards.votes.errors.element')]);
        }

        DB::transaction(function () use ($board, $user, $eid, $delta) {
            $rows = DB::table('board_votes')->where('board_id', $board->id)->where('user_id', $user->id)->lockForUpdate()->get();
            $current = (int) ($rows->firstWhere('eid', $eid)->dots ?? 0);
            $used = (int) $rows->sum('dots');
            if ($delta > 0) {
                if ($used >= $board->votes_per) {
                    throw ValidationException::withMessages(['vote' => __('boards.votes.errors.none_left')]);
                }
                $now = now()->utc()->format('Y-m-d H:i:s');
                DB::table('board_votes')->upsert([['board_id' => $board->id, 'eid' => $eid, 'user_id' => $user->id, 'dots' => $current + 1, 'created_at' => $now, 'updated_at' => $now]], ['board_id', 'eid', 'user_id'], ['dots', 'updated_at']);
            } elseif ($current > 0) {
                $q = DB::table('board_votes')->where('board_id', $board->id)->where('eid', $eid)->where('user_id', $user->id);
                $current === 1 ? $q->delete() : $q->update(['dots' => $current - 1, 'updated_at' => now()->utc()->format('Y-m-d H:i:s')]);
            }
        });
    }

    /** Start, end or empty a vote. Needs the right to edit the board. */
    public function session(Board $board, User $user, string $action, ?int $per = null): Board
    {
        abort_unless(! $board->isArchived() && $this->access->canEdit($user, $board), 403);
        match ($action) {
            'open' => $board->forceFill(['votes_open' => true, 'votes_per' => max(1, min(20, $per ?? (int) $board->votes_per))])->save(),
            'close' => $board->forceFill(['votes_open' => false])->save(),
            'clear' => DB::table('board_votes')->where('board_id', $board->id)->delete(),
            default => throw ValidationException::withMessages(['action' => __('boards.votes.errors.action')]),
        };
        if ($action === 'open') {
            DB::table('board_votes')->where('board_id', $board->id)->delete(); // a new vote starts from nothing
        }

        return $board->fresh();
    }

    // ── Laser pointer ─────────────────────────────────────────────────────────────────────────

    /** Say where I am pointing (null: I stopped). Lives for a few seconds in the cache: nothing is stored. */
    public function laser(Board $board, User $user, ?float $x, ?float $y): void
    {
        $this->mayJoin($board, $user, true);
        $registry = "board-laser:{$board->id}:users";
        $ids = (array) Cache::get($registry, []);
        if ($x === null || $y === null) {
            Cache::forget("board-laser:{$board->id}:{$user->id}");

            return;
        }
        Cache::put("board-laser:{$board->id}:{$user->id}", ['x' => round($this->coordinate($x), 1), 'y' => round($this->coordinate($y), 1), 'at' => microtime(true)], self::LASER_SECONDS);
        if (! in_array($user->id, $ids, true)) {
            Cache::put($registry, array_slice(array_values(array_unique([...$ids, $user->id])), -50), 600);
        }
    }

    /** The other people pointing right now. @return array<int, array{id: int, name: string, initials: string, color: int, x: float, y: float}> */
    public function lasers(Board $board, User $me): array
    {
        $ids = (array) Cache::get("board-laser:{$board->id}:users", []);
        $out = [];
        foreach ($ids as $id) {
            if ($id === $me->id || ! ($p = Cache::get("board-laser:{$board->id}:{$id}"))) {
                continue;
            }
            $name = (string) DB::table('users')->where('id', $id)->value('name');
            $out[] = ['id' => (int) $id, 'name' => $name, 'initials' => $this->initials($name), 'color' => $id % 8, 'x' => $p['x'], 'y' => $p['y']];
        }

        return $out;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────────────

    /** @throws HttpException */
    private function mayJoin(Board $board, User $user, bool $archivedToo = false): void
    {
        abort_unless($this->access->canView($user, $board), 404);
        abort_if($board->isArchived() && ! $archivedToo, 403);
    }

    private function coordinate(mixed $v): float
    {
        return max(-1_000_000, min(1_000_000, is_numeric($v) ? (float) $v : 0.0));
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1).(count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    }
}
