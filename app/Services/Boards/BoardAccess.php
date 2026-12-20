<?php

namespace App\Services\Boards;

use App\Models\Board;
use App\Models\BoardMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may do what with a board. One place, used by the pages, the sync endpoints and the tests.
 *
 *   personal    its owner, and the people it is shared with (view or edit);
 *   department  the department's people (view, or edit when "members can edit"), plus the department's managers;
 *   everyone    every signed-in person with boards.view (view, or edit when "members can edit"). The owner and
 *               boards.manage always can, so a company-wide board can be read like an announcement.
 *
 * "boards.manage" never opens somebody's personal board: those are as private as to-dos.
 */
class BoardAccess
{
    public const NONE = 0;

    public const VIEW = 1;

    public const EDIT = 2;

    public const OWNER = 3;

    public function level(?User $user, Board $board): int
    {
        if (! $user || ! $user->is_active || ! $user->hasPermission('boards.view')) {
            return self::NONE;
        }

        $level = self::NONE;
        if ($board->owner_id === $user->id) {
            $level = self::OWNER;
        }
        if ($board->scope !== Board::PERSONAL && $user->hasPermission('boards.manage', $board)) {
            $level = self::OWNER;
        }
        if ($level === self::OWNER) {
            return $level;
        }

        $member = BoardMember::query()->where('board_id', $board->id)->where('user_id', $user->id)->value('role');
        if ($member !== null) {
            $level = max($level, $member === 'edit' ? self::EDIT : self::VIEW);
        }

        $open = $board->members_can_edit ? self::EDIT : self::VIEW;
        if ($board->scope === Board::EVERYONE) {
            $level = max($level, $open);
        } elseif ($board->scope === Board::DEPARTMENT && in_array($board->department_id, $user->departmentIds(), true)) {
            $level = max($level, $open);
        }

        return $level;
    }

    public function canView(?User $user, Board $board): bool
    {
        return $this->level($user, $board) >= self::VIEW;
    }

    public function canEdit(?User $user, Board $board): bool
    {
        return ! $board->isArchived() && $this->level($user, $board) >= self::EDIT;
    }

    /** Rename, share, archive, delete. */
    public function canAdminister(?User $user, Board $board): bool
    {
        return $this->level($user, $board) >= self::OWNER;
    }

    /** May this person start a board of that kind? */
    public function canCreate(User $user, string $scope, ?int $departmentId = null): bool
    {
        if (! $user->is_active || ! $user->hasPermission('boards.view')) {
            return false;
        }

        return match ($scope) {
            Board::PERSONAL => $user->hasPermission('boards.create'),
            Board::DEPARTMENT => $departmentId !== null
                && $user->hasPermission('boards.create')
                && (in_array($departmentId, $user->departmentIds(), true) || $user->hasPermission('boards.manage', $departmentId)),
            Board::EVERYONE => $user->hasPermission('boards.publish'),
            default => false,
        };
    }

    /** The departments this person may start a department board in. @return int[] */
    public function departmentsFor(User $user): array
    {
        if (! $user->hasPermission('boards.create')) {
            return [];
        }

        return array_values(array_unique(array_merge($user->departmentIds(), $user->departmentIdsWith('boards.manage'))));
    }

    /** Every board this person can open. */
    public function visibleTo(User $user): Builder
    {
        $departments = $user->departmentIds();
        $managed = $user->departmentIdsWith('boards.manage');

        return Board::query()->where(function (Builder $q) use ($user, $departments, $managed) {
            $q->where('owner_id', $user->id)
                ->orWhereIn('id', BoardMember::query()->where('user_id', $user->id)->select('board_id'))
                ->orWhere('scope', Board::EVERYONE)
                ->orWhere(fn (Builder $d) => $d->where('scope', Board::DEPARTMENT)->whereIn('department_id', array_merge($departments, $managed)));
        });
    }
}
