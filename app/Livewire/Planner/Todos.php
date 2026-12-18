<?php

namespace App\Livewire\Planner;

use App\Models\Todo;
use App\Models\User;
use App\Services\Rooms\Zone;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The signed-in person's to-dos. Every read and write is scoped to them; ids sent by the browser are only ever looked up among their own. */
class Todos extends Component
{
    public const MAX_OPEN = 500;

    public string $title = '';

    public ?string $due = null;

    public bool $important = false;

    #[Locked]
    public ?int $editId = null;

    public string $editTitle = '';

    public string $editNotes = '';

    public ?string $editDue = null;

    public bool $editImportant = false;

    public bool $showDone = false;

    public function add(): void
    {
        $me = $this->me();
        $this->validate([
            'title' => ['required', 'string', 'max:160'], 'due' => ['nullable', 'date_format:Y-m-d'], 'important' => ['boolean'],
        ], [], ['title' => __('planner.todos.title'), 'due' => __('planner.todos.due')]);
        if (Todo::of($me)->open()->count() >= self::MAX_OPEN) {
            $this->addError('title', __('planner.todos.limit', ['max' => self::MAX_OPEN]));

            return;
        }

        Todo::create(['user_id' => $me->id, 'title' => trim($this->title), 'due_on' => $this->due ?: null, 'important' => $this->important]);
        $this->reset('title', 'due', 'important');
    }

    public function toggle(int $id): void
    {
        $todo = $this->own($id);
        $todo->update(['done_at' => $todo->isDone() ? null : now()]);
    }

    public function edit(int $id): void
    {
        $todo = $this->own($id);
        $this->resetErrorBag();
        $this->editId = $todo->id;
        $this->editTitle = $todo->title;
        $this->editNotes = (string) $todo->notes;
        $this->editDue = $todo->due_on?->format('Y-m-d');
        $this->editImportant = $todo->important;
    }

    public function save(): void
    {
        $todo = $this->own((int) $this->editId);
        $this->validate([
            'editTitle' => ['required', 'string', 'max:160'], 'editNotes' => ['nullable', 'string', 'max:2000'],
            'editDue' => ['nullable', 'date_format:Y-m-d'], 'editImportant' => ['boolean'],
        ], [], ['editTitle' => __('planner.todos.title'), 'editNotes' => __('planner.todos.notes'), 'editDue' => __('planner.todos.due')]);

        $todo->update([
            'title' => trim($this->editTitle), 'notes' => trim($this->editNotes) ?: null, 'due_on' => $this->editDue ?: null, 'important' => $this->editImportant,
        ]);
        $this->cancel();
    }

    public function cancel(): void
    {
        $this->reset('editId', 'editTitle', 'editNotes', 'editDue', 'editImportant');
        $this->resetErrorBag();
    }

    public function remove(int $id): void
    {
        $this->own($id)->delete();
        if ($this->editId === $id) {
            $this->cancel();
        }
    }

    public function clearDone(): void
    {
        Todo::of($this->me())->whereNotNull('done_at')->delete();
    }

    public function render()
    {
        $me = $this->me();
        $today = Zone::now()->format('Y-m-d');
        $open = Todo::of($me)->open()->orderByDesc('important')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get();
        $due = fn (Todo $t) => $t->due_on?->format('Y-m-d');

        return view('livewire.planner.todos', [
            'today' => $today,
            'overdue' => $open->filter(fn ($t) => $due($t) !== null && $due($t) < $today),
            'todayList' => $open->filter(fn ($t) => $due($t) === $today),
            'upcoming' => $open->filter(fn ($t) => $due($t) !== null && $due($t) > $today),
            'someday' => $open->filter(fn ($t) => $due($t) === null),
            'done' => Todo::of($me)->whereNotNull('done_at')->orderByDesc('done_at')->limit(30)->get(),
            'doneCount' => Todo::of($me)->whereNotNull('done_at')->count(),
        ])->title(__('planner.nav.todos'));
    }

    private function own(int $id): Todo
    {
        return Todo::of($this->me())->findOrFail($id);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me && $me->is_active && $me->can('planner.use'), 403);

        return $me;
    }
}
