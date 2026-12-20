<?php

namespace App\Services\Boards;

use App\Models\Board;
use App\Models\BoardElement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saving and reading board changes. Every saved batch raises the board's rev by one and stamps the elements it touched
 * with that rev, so "what changed since I last looked" is one query: elements with rev > N. The last save of an element
 * wins. Nothing here trusts the browser: each element goes through ElementSchema, and locked things stay put.
 */
class BoardSync
{
    public const MAX_OPS = 300;

    public const MAX_ELEMENTS = 3000;

    /** A pointer older than this many seconds no longer counts as "here". */
    public const PRESENCE_SECONDS = 12;

    /** Elements of a board, as the browser holds them. */
    public function snapshot(Board $board): array
    {
        return BoardElement::query()->where('board_id', $board->id)->live()->orderBy('z')->orderBy('id')->get()->map->toClient()->all();
    }

    /**
     * Apply a batch of changes.
     *
     * @param  array<int, mixed>  $ops
     * @return array{rev: int, applied: int, rejected: string[]}
     */
    public function push(Board $board, User $user, array $ops): array
    {
        $ops = array_slice(array_values($ops), 0, self::MAX_OPS);

        return DB::transaction(function () use ($board, $user, $ops) {
            $fresh = Board::query()->lockForUpdate()->findOrFail($board->id);
            $rev = $fresh->rev + 1;

            $clean = [];
            $rejected = [];
            foreach ($ops as $raw) {
                $op = is_array($raw) ? ElementSchema::clean($raw) : null;
                if ($op === null) {
                    if (is_array($raw) && is_string($raw['id'] ?? null)) {
                        $rejected[] = $raw['id'];
                    }

                    continue;
                }
                $clean[$op['eid']] = $op; // the last change to the same element in one batch wins
            }

            $existing = BoardElement::query()->where('board_id', $fresh->id)->whereIn('eid', array_keys($clean))->get()->keyBy('eid');
            $live = BoardElement::query()->where('board_id', $fresh->id)->live()->count();
            $applied = 0;

            foreach ($clean as $eid => $op) {
                $el = $existing[$eid] ?? null;

                if ($op['del']) {
                    if ($el && ! $el->deleted) {
                        if ($el->locked) {
                            $rejected[] = $eid;

                            continue;
                        }
                        $el->forceFill(['deleted' => true, 'rev' => $rev, 'updated_by' => $user->id])->save();
                        $live--;
                        $applied++;
                    }

                    continue;
                }

                $props = $op['props'];
                $fields = $op['fields'];

                if (! $el || $el->deleted) {
                    // A new element, or one coming back (undo of a delete): it must say what it is.
                    if (! isset($fields['type']) || $live >= self::MAX_ELEMENTS) {
                        $rejected[] = $eid;

                        continue;
                    }
                    $el ??= new BoardElement(['board_id' => $fresh->id, 'eid' => $eid]);
                    $el->forceFill(['type' => $fields['type'], 'deleted' => false, 'locked' => false, 'props' => [], 'x' => 0, 'y' => 0, 'w' => 0, 'h' => 0, 'z' => 0]);
                    $live++;
                } else {
                    if ($el->locked && ($fields['locked'] ?? true) !== false) {
                        $rejected[] = $eid;

                        continue;
                    }
                    unset($fields['type']); // what an element is does not change
                }

                $merged = ElementSchema::props($el->type, $props ?? ($el->props ?? []));

                if ($el->type === 'image' && (empty($merged['file']) || ! is_file(ImageStore::path($fresh, $merged['file'])))) {
                    $rejected[] = $eid; // a picture that was never uploaded to this board

                    continue;
                }

                $el->forceFill($fields)->forceFill(['props' => $merged, 'rev' => $rev, 'updated_by' => $user->id])->save();
                $applied++;
            }

            if ($applied > 0) {
                $fresh->forceFill(['rev' => $rev])->save();
            }

            return ['rev' => $fresh->rev, 'applied' => $applied, 'rejected' => array_values(array_unique($rejected))];
        });
    }

    /**
     * What changed after revision $since (and, if given, before revision $before).
     *
     * @return array{full: bool, elements: array<int, array>, removed: string[]}
     */
    public function changes(Board $board, int $since, ?int $before = null): array
    {
        $full = $since <= 0 || $since < $board->floor;
        if (! $full && $since >= $board->rev) {
            return ['full' => false, 'elements' => [], 'removed' => []];
        }

        $q = BoardElement::query()->where('board_id', $board->id)->orderBy('z')->orderBy('id');
        if ($full) {
            $q->live();
        } else {
            $q->where('rev', '>', $since);
        }
        if ($before !== null && ! $full) {
            $q->where('rev', '<', $before);
        }
        $rows = $q->get();

        return [
            'full' => $full,
            'elements' => $rows->where('deleted', false)->map->toClient()->values()->all(),
            'removed' => $full ? [] : $rows->where('deleted', true)->pluck('eid')->values()->all(),
        ];
    }

    // ── Who is here ───────────────────────────────────────────────────────────────────────────

    public function touch(Board $board, User $user, ?float $x, ?float $y): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('board_presence')->upsert(
            [['board_id' => $board->id, 'user_id' => $user->id, 'x' => $x, 'y' => $y, 'seen_at' => $now]],
            ['board_id', 'user_id'], ['x', 'y', 'seen_at'],
        );

        if (random_int(1, 60) === 1) { // tidy up now and then, no scheduler needed
            DB::table('board_presence')->where('seen_at', '<', now()->utc()->subHour()->format('Y-m-d H:i:s'))->delete();
        }
    }

    /** The other people looking at this board right now. @return array<int, array{id: int, name: string, initials: string, color: int, x: ?float, y: ?float}> */
    public function others(Board $board, User $me): array
    {
        $since = now()->utc()->subSeconds(self::PRESENCE_SECONDS)->format('Y-m-d H:i:s');

        return DB::table('board_presence')
            ->join('users', 'users.id', '=', 'board_presence.user_id')
            ->where('board_presence.board_id', $board->id)
            ->where('board_presence.user_id', '!=', $me->id)
            ->where('board_presence.seen_at', '>=', $since)
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'board_presence.x', 'board_presence.y'])
            ->map(fn ($r) => [
                'id' => (int) $r->id, 'name' => $r->name, 'initials' => self::initials($r->name), 'color' => (int) $r->id % 8,
                'x' => $r->x === null ? null : (float) $r->x, 'y' => $r->y === null ? null : (float) $r->y,
            ])->all();
    }

    public function markRead(Board $board, User $user, ?int $rev): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        DB::table('board_reads')->upsert(
            [['board_id' => $board->id, 'user_id' => $user->id, 'rev' => (int) $rev, 'created_at' => $now, 'updated_at' => $now]],
            ['board_id', 'user_id'], ['rev', 'updated_at'],
        );
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1).(count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    }
}
