<?php

namespace App\Livewire\People;

use App\Models\Department;
use App\Models\User;
use App\Services\QuickActions\When;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Colleagues: who works here, in which department, and how to reach them. Needs "directory.browse". */
class Index extends Component
{
    public const PAGE = 24;

    #[Url(as: 'q', except: '')]
    public string $q = '';

    #[Url(as: 'dept', except: '')]
    public string $department = '';

    public int $limit = self::PAGE;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('directory.browse'), 403);
    }

    public function updatedQ(): void
    {
        $this->limit = self::PAGE;
    }

    public function updatedDepartment(): void
    {
        $this->limit = self::PAGE;
    }

    public function more(): void
    {
        $this->limit += self::PAGE;
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('directory.browse'), 403);

        $departments = Department::orderBy('sort_order')->get();
        $query = User::where('is_active', true)->with('departments:id')->orderBy('name');
        if ($this->department !== '' && $departments->contains('key', $this->department)) {
            $id = $departments->firstWhere('key', $this->department)->id;
            $query->whereHas('departments', fn ($q) => $q->where('departments.id', $id));
        }
        $people = $query->get(['id', 'name', 'email', 'job_title']);

        // Every word typed has to be found, ignoring capitals and Greek accents (a database LIKE does not do that everywhere).
        $terms = preg_split('/\s+/u', When::fold(trim($this->q)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($terms) {
            $byId = $departments->keyBy('id');
            $people = $people->filter(function (User $u) use ($terms, $byId) {
                $text = When::fold($u->name.' '.$u->job_title.' '.$u->email.' '.$u->departments->map(fn ($d) => $byId[$d->id]->label())->implode(' '));

                return collect($terms)->every(fn ($t) => str_contains($text, $t));
            })->values();
        }

        return view('livewire.people.index', [
            'people' => $people->take($this->limit), 'total' => $people->count(), 'departments' => $departments,
            'byId' => $departments->keyBy('id'),
        ])->title(__('people.title'));
    }
}
