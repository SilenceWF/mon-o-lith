<?php

namespace App\Livewire\Boards;

use App\Models\Board;
use App\Models\Department;
use App\Services\Boards\BoardAccess;
use App\Services\Boards\BoardPreview;
use App\Services\Boards\Boards;
use App\Services\Boards\BoardTemplates;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The list of boards a person can open: theirs, their departments', and the company's. */
class Index extends Component
{
    public const PER_PAGE = 24;

    #[Url(as: 'tab')]
    public string $tab = 'mine';

    #[Url(as: 'q')]
    public string $q = '';

    public int $limit = self::PER_PAGE;

    // New board
    public bool $creating = false;

    public string $cTitle = '';

    public string $cScope = Board::PERSONAL;

    public ?int $cDepartment = null;

    public string $cTemplate = 'blank';

    public bool $cEdit = false;

    #[Locked]
    public ?int $confirmDeleteId = null;

    public function updatedQ(): void
    {
        $this->limit = self::PER_PAGE;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['mine', 'departments', 'everyone', 'archived'], true) ? $tab : 'mine';
        $this->limit = self::PER_PAGE;
    }

    public function more(): void
    {
        $this->limit += self::PER_PAGE;
    }

    // ── New board ─────────────────────────────────────────────────────────────────────────────

    public function openCreate(): void
    {
        $access = app(BoardAccess::class);
        $me = auth()->user();
        $this->resetErrorBag();
        $this->cTitle = '';
        $this->cTemplate = 'blank';
        $this->cScope = match ($this->tab) {
            'departments' => $access->departmentsFor($me) ? Board::DEPARTMENT : Board::PERSONAL,
            'everyone' => $me->hasPermission('boards.publish') ? Board::EVERYONE : Board::PERSONAL,
            default => Board::PERSONAL,
        };
        $this->cDepartment = $access->departmentsFor($me)[0] ?? null;
        $this->cEdit = $this->cScope === Board::DEPARTMENT;
        $this->creating = true;
    }

    public function updatedCScope(): void
    {
        $this->cEdit = $this->cScope === Board::DEPARTMENT;
    }

    public function create()
    {
        $me = auth()->user();
        $this->validate([
            'cTitle' => ['required', 'string', 'max:120'],
            'cScope' => ['required', 'in:'.implode(',', Board::SCOPES)],
            'cTemplate' => ['required', 'in:'.implode(',', BoardTemplates::KEYS)],
            'cDepartment' => ['nullable', 'integer'],
        ], [], ['cTitle' => __('boards.fields.title')]);

        try {
            $board = app(Boards::class)->create($me, [
                'title' => $this->cTitle, 'scope' => $this->cScope, 'department_id' => $this->cDepartment, 'members_can_edit' => $this->cEdit,
            ], $this->cTemplate);
        } catch (InvalidArgumentException $e) {
            $this->addError('cScope', $e->getMessage());

            return null;
        }

        return $this->redirectRoute('boards.show', $board, navigate: true);
    }

    // ── Cards ─────────────────────────────────────────────────────────────────────────────────

    public function duplicate(int $id): void
    {
        $board = $this->find($id);
        if (! app(BoardAccess::class)->canView(auth()->user(), $board) || ! auth()->user()->hasPermission('boards.create')) {
            abort(403);
        }
        app(Boards::class)->duplicate(auth()->user(), $board, __('boards.copy_of', ['title' => $board->title]));
        $this->dispatch('toast', text: __('boards.duplicated'));
    }

    public function archive(int $id, bool $archive = true): void
    {
        $board = $this->find($id);
        abort_unless(app(BoardAccess::class)->canAdminister(auth()->user(), $board), 403);
        app(Boards::class)->archive($board, $archive);
    }

    public function togglePin(int $id): void
    {
        $board = $this->find($id);
        abort_unless($board->scope === Board::EVERYONE && app(BoardAccess::class)->canAdminister(auth()->user(), $board) && auth()->user()->hasPermission('boards.publish'), 403);
        $board->update(['pinned' => ! $board->pinned]);
    }

    public function askDelete(int $id): void
    {
        $board = $this->find($id);
        abort_unless(app(BoardAccess::class)->canAdminister(auth()->user(), $board), 403);
        $this->confirmDeleteId = $board->id;
    }

    public function cancelDelete(): void
    {
        $this->confirmDeleteId = null;
    }

    public function delete(): void
    {
        $board = $this->find((int) $this->confirmDeleteId);
        abort_unless(app(BoardAccess::class)->canAdminister(auth()->user(), $board), 403);
        app(Boards::class)->delete($board);
        $this->confirmDeleteId = null;
    }

    private function find(int $id): Board
    {
        $board = Board::find($id);
        abort_if(! $board || ! app(BoardAccess::class)->canView(auth()->user(), $board), 404);

        return $board;
    }

    public function render()
    {
        $me = auth()->user();
        $access = app(BoardAccess::class);

        $query = $access->visibleTo($me)->with(['owner:id,name', 'department:id,name']);
        $query = match ($this->tab) {
            'departments' => $query->active()->where('scope', Board::DEPARTMENT),
            'everyone' => $query->active()->where('scope', Board::EVERYONE),
            'archived' => $query->whereNotNull('archived_at'),
            default => $query->active()->where('scope', Board::PERSONAL),
        };
        $term = trim($this->q);
        if ($term !== '') {
            $query->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('description', 'like', '%'.addcslashes($term, '%_\\').'%'));
        }
        $query->orderByDesc('pinned')->orderByDesc('updated_at')->orderByDesc('id');

        $total = (clone $query)->count();
        $boards = $query->limit($this->limit)->get();

        $reads = DB::table('board_reads')->where('user_id', $me->id)->whereIn('board_id', $boards->pluck('id'))->pluck('rev', 'board_id');
        $mineDepartments = Department::query()->whereIn('id', $access->departmentsFor($me))->orderBy('sort_order')->get();

        return view('livewire.boards.index', [
            'boards' => $boards,
            'total' => $total,
            'reads' => $reads,
            'access' => $access,
            'canPublish' => $me->hasPermission('boards.publish'),
            'canCreate' => $me->hasPermission('boards.create') || $me->hasPermission('boards.publish'),
            'departments' => $mineDepartments,
            'templates' => BoardTemplates::KEYS,
            'icons' => BoardTemplates::ICONS,
            'previews' => app(BoardPreview::class),
        ])->title(__('boards.title'));
    }
}
