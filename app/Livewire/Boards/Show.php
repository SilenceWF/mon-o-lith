<?php

namespace App\Livewire\Boards;

use App\Models\Board;
use App\Models\BoardMember;
use App\Models\Department;
use App\Models\User;
use App\Services\Boards\BoardAccess;
use App\Services\Boards\Boards;
use App\Services\Boards\BoardSync;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One board: the canvas (all of it is in the browser) and, around it, naming, sharing and archiving. */
class Show extends Component
{
    #[Locked]
    public int $boardId;

    public bool $renaming = false;

    public string $rTitle = '';

    public string $rDescription = '';

    public bool $sharing = false;

    public string $sScope = Board::PERSONAL;

    public ?int $sDepartment = null;

    public bool $sEdit = false;

    public string $sSearch = '';

    public string $sRole = 'edit';

    public bool $confirmDelete = false;

    public function mount(Board $board): void
    {
        abort_unless(app(BoardAccess::class)->canView(auth()->user(), $board), 404);
        $this->boardId = $board->id;
        app(BoardSync::class)->markRead($board, auth()->user(), $board->rev);
    }

    private function board(): Board
    {
        $board = Board::findOrFail($this->boardId);
        abort_unless(app(BoardAccess::class)->canView(auth()->user(), $board), 404);

        return $board;
    }

    private function admin(): Board
    {
        $board = $this->board();
        abort_unless(app(BoardAccess::class)->canAdminister(auth()->user(), $board), 403);

        return $board;
    }

    // ── Name ──────────────────────────────────────────────────────────────────────────────────

    public function startRename(): void
    {
        $board = $this->admin();
        $this->resetErrorBag();
        $this->rTitle = $board->title;
        $this->rDescription = (string) $board->description;
        $this->renaming = true;
    }

    public function saveRename(): void
    {
        $board = $this->admin();
        $this->validate(['rTitle' => ['required', 'string', 'max:120'], 'rDescription' => ['nullable', 'string', 'max:280']], [], ['rTitle' => __('boards.fields.title'), 'rDescription' => __('boards.fields.description')]);
        app(Boards::class)->rename($board, $this->rTitle, $this->rDescription);
        $this->renaming = false;
    }

    // ── Sharing ───────────────────────────────────────────────────────────────────────────────

    public function openShare(): void
    {
        $board = $this->admin();
        $this->sScope = $board->scope;
        $this->sDepartment = $board->department_id;
        $this->sEdit = $board->members_can_edit;
        $this->sSearch = '';
        $this->resetErrorBag();
        $this->sharing = true;
    }

    public function saveAudience(): void
    {
        $board = $this->admin();
        $me = auth()->user();
        $this->validate(['sScope' => ['required', 'in:'.implode(',', Board::SCOPES)], 'sDepartment' => ['nullable', 'integer']]);

        $changedAudience = $this->sScope !== $board->scope || ($this->sScope === Board::DEPARTMENT && $this->sDepartment !== $board->department_id);
        if ($changedAudience && ! app(BoardAccess::class)->canCreate($me, $this->sScope, $this->sScope === Board::DEPARTMENT ? $this->sDepartment : null)) {
            $this->addError('sScope', __('boards.errors.not_allowed'));

            return;
        }
        // A personal board moved to a department or the company stays with its owner, who keeps running it.
        app(Boards::class)->setScope($board, $this->sScope, $this->sDepartment, $this->sScope === Board::PERSONAL ? false : $this->sEdit);
        $this->dispatch('toast', text: __('ui.saved'));
    }

    public function addMember(int $userId): void
    {
        $board = $this->admin();
        $user = User::query()->where('is_active', true)->findOrFail($userId);
        if ($user->id === $board->owner_id) {
            return;
        }
        app(Boards::class)->share($board, $user, $this->sRole);
        $this->sSearch = '';
    }

    public function setRole(int $userId, string $role): void
    {
        $board = $this->admin();
        $member = BoardMember::query()->where('board_id', $board->id)->where('user_id', $userId)->firstOrFail();
        app(Boards::class)->share($board, $member->user, $role);
    }

    public function removeMember(int $userId): void
    {
        $board = $this->admin();
        $member = BoardMember::query()->where('board_id', $board->id)->where('user_id', $userId)->first();
        if ($member) {
            app(Boards::class)->unshare($board, $member->user);
        }
    }

    // ── Lifecycle ─────────────────────────────────────────────────────────────────────────────

    public function archive(bool $archive = true): void
    {
        app(Boards::class)->archive($this->admin(), $archive);
        $this->dispatch('toast', text: $archive ? __('boards.archived_done') : __('boards.restored_done'));
    }

    public function duplicate()
    {
        $board = $this->board();
        abort_unless(auth()->user()->hasPermission('boards.create'), 403);
        $copy = app(Boards::class)->duplicate(auth()->user(), $board, __('boards.copy_of', ['title' => $board->title]));

        return $this->redirectRoute('boards.show', $copy, navigate: true);
    }

    public function delete()
    {
        app(Boards::class)->delete($this->admin());

        return $this->redirectRoute('boards.index', navigate: true);
    }

    public function render()
    {
        $board = $this->board();
        $me = auth()->user();
        $access = app(BoardAccess::class);
        $level = $access->level($me, $board);

        $members = $matches = collect();
        $departments = collect();
        if ($this->sharing && $level >= BoardAccess::OWNER) {
            $members = BoardMember::query()->where('board_id', $board->id)->with('user:id,name,email')->get()->sortBy(fn ($m) => $m->user?->name)->values();
            $term = trim($this->sSearch);
            if (mb_strlen($term) >= 2) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $matches = User::query()->where('is_active', true)->where('id', '!=', $board->owner_id)
                    ->whereNotIn('id', $members->pluck('user_id'))
                    ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orderBy('name')->limit(6)->get(['id', 'name', 'email']);
            }
            $ids = array_unique(array_merge($access->departmentsFor($me), $board->department_id ? [$board->department_id] : []));
            $departments = Department::query()->whereIn('id', $ids)->orderBy('sort_order')->get();
        }

        return view('livewire.boards.show', [
            'board' => $board,
            'level' => $level,
            'canEdit' => $access->canEdit($me, $board),
            'canAdmin' => $level >= BoardAccess::OWNER,
            'canCreate' => $me->hasPermission('boards.create'),
            'canPublish' => $me->hasPermission('boards.publish'),
            'members' => $members,
            'matches' => $matches,
            'departments' => $departments,
            'elements' => app(BoardSync::class)->snapshot($board),
            'owner' => $board->owner,
        ])->title($board->title);
    }
}
