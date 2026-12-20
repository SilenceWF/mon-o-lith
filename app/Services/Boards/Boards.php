<?php

namespace App\Services\Boards;

use App\Models\Board;
use App\Models\BoardElement;
use App\Models\BoardMember;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/** Creating, sharing, archiving and deleting boards. Who may do it is BoardAccess's call; this only does it (and records it). */
class Boards
{
    public function __construct(private BoardAccess $access, private BoardSync $sync, private BoardTemplates $templates) {}

    /**
     * @param  array{title: string, description?: ?string, scope: string, department_id?: ?int, surface?: ?string, members_can_edit?: ?bool}  $data
     *
     * @throws InvalidArgumentException when this person may not start that kind of board
     */
    public function create(User $by, array $data, string $template = 'blank'): Board
    {
        $scope = $data['scope'];
        $departmentId = $scope === Board::DEPARTMENT ? (int) ($data['department_id'] ?? 0) : null;
        if (! in_array($scope, Board::SCOPES, true) || ! $this->access->canCreate($by, $scope, $departmentId)) {
            throw new InvalidArgumentException(__('boards.errors.not_allowed'));
        }

        $board = DB::transaction(function () use ($by, $data, $scope, $departmentId, $template) {
            $board = Board::create([
                'title' => trim($data['title']),
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'scope' => $scope,
                'owner_id' => $by->id,
                'department_id' => $departmentId,
                'surface' => in_array($data['surface'] ?? 'dots', Board::SURFACES, true) ? ($data['surface'] ?? 'dots') : 'dots',
                // Departments work on their boards together; a company-wide board is read-only to others, like an announcement.
                'members_can_edit' => (bool) ($data['members_can_edit'] ?? ($scope === Board::DEPARTMENT)),
            ]);
            if (in_array($template, BoardTemplates::KEYS, true) && $template !== 'blank') {
                $this->sync->push($board, $by, $this->templates->build($template));
                $board->refresh();
            }

            return $board;
        });

        $this->sync->markRead($board, $by, $board->rev);
        Audit::log('board.created', $board, ['scope' => $scope, 'department_id' => $departmentId, 'template' => $template]);

        return $board;
    }

    /** A copy with everything on it (the people it is shared with are not copied). Pictures are copied too. */
    public function duplicate(User $by, Board $source, string $title): Board
    {
        $copy = DB::transaction(function () use ($by, $source, $title) {
            $copy = $source->replicate(['rev', 'floor', 'archived_at', 'pinned'])->forceFill([
                'title' => $title, 'owner_id' => $by->id, 'scope' => Board::PERSONAL, 'department_id' => null, 'members_can_edit' => false, 'rev' => 0, 'floor' => 0,
            ]);
            $copy->save();

            $rows = BoardElement::query()->where('board_id', $source->id)->live()->get()->map(fn (BoardElement $e) => [
                'id' => $e->eid, 'type' => $e->type, 'x' => $e->x, 'y' => $e->y, 'w' => $e->w, 'h' => $e->h, 'z' => $e->z, 'locked' => $e->locked, 'props' => $e->props ?? [],
            ])->all();
            if (File::isDirectory($source->dir())) {
                File::copyDirectory($source->dir(), $copy->dir());
            }
            foreach (array_chunk($rows, BoardSync::MAX_OPS) as $chunk) {
                $this->sync->push($copy, $by, $chunk);
            }

            return $copy->refresh();
        });

        $this->sync->markRead($copy, $by, $copy->rev);
        Audit::log('board.duplicated', $copy, ['from' => $source->id]);

        return $copy;
    }

    public function rename(Board $board, string $title, ?string $description): void
    {
        $board->update(['title' => trim($title), 'description' => trim((string) $description) ?: null]);
        Audit::log('board.renamed', $board);
    }

    public function archive(Board $board, bool $archive = true): void
    {
        $board->forceFill(['archived_at' => $archive ? now() : null])->save();
        Audit::log($archive ? 'board.archived' : 'board.restored', $board);
    }

    public function delete(Board $board): void
    {
        Audit::log('board.deleted', $board, ['title' => $board->title, 'scope' => $board->scope]);
        $dir = $board->dir();
        $board->delete();
        File::deleteDirectory($dir);
    }

    /** Move a board to another audience. The caller checked canCreate() for the new one. */
    public function setScope(Board $board, string $scope, ?int $departmentId, bool $membersCanEdit): void
    {
        $board->forceFill([
            'scope' => $scope, 'department_id' => $scope === Board::DEPARTMENT ? $departmentId : null,
            'members_can_edit' => $membersCanEdit, 'pinned' => $scope === Board::EVERYONE ? $board->pinned : false,
        ])->save();
        Audit::log('board.scope_changed', $board, ['scope' => $scope, 'department_id' => $board->department_id, 'members_can_edit' => $membersCanEdit]);
    }

    public function share(Board $board, User $with, string $role): void
    {
        BoardMember::updateOrCreate(['board_id' => $board->id, 'user_id' => $with->id], ['role' => $role === 'edit' ? 'edit' : 'view']);
        Audit::log('board.shared', $board, ['user_id' => $with->id, 'role' => $role]);
    }

    public function unshare(Board $board, User $with): void
    {
        BoardMember::query()->where('board_id', $board->id)->where('user_id', $with->id)->delete();
        Audit::log('board.unshared', $board, ['user_id' => $with->id]);
    }
}
