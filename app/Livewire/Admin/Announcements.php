<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Models\Announcement;
use App\Models\Department;
use App\Services\Audit;
use App\Services\Rooms\Zone;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Announcements: short notices that appear as a banner under the header for everybody, or for some departments, for a while. */
class Announcements extends Component
{
    use AuthorizesAdmin;

    public bool $editing = false;

    /** null while making a new one. */
    #[Locked]
    public ?int $editId = null;

    /** @var array<string, string> by language */
    public array $title = [];

    /** @var array<string, string> by language */
    public array $body = [];

    public string $level = 'info';

    public string $audience = 'all';

    /** @var array<int, int|string> */
    public array $departmentIds = [];

    public string $starts = '';

    public string $ends = '';

    public string $link = '';

    public bool $dismissible = true;

    public bool $notify = false;

    public function mount(): void
    {
        $this->allow('announcements.manage');
    }

    /** @return string[] the languages of the company */
    private function locales(): array
    {
        return array_values((array) setting('locales', ['el', 'en']));
    }

    public function create(): void
    {
        $this->allow('announcements.manage');
        $this->resetForm();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->allow('announcements.manage');
        $a = Announcement::with('departments:id')->findOrFail($id);
        $this->resetForm();
        $this->editId = $a->id;
        foreach ($this->locales() as $l) {
            $this->title[$l] = (string) ($a->title[$l] ?? '');
            $this->body[$l] = (string) ($a->body[$l] ?? '');
        }
        $this->level = $a->level;
        $this->audience = $a->audience;
        $this->departmentIds = $a->departments->pluck('id')->map(fn ($i) => (string) $i)->all();
        $this->starts = $a->starts_at ? Zone::local($a->starts_at)->format('Y-m-d\TH:i') : '';
        $this->ends = $a->ends_at ? Zone::local($a->ends_at)->format('Y-m-d\TH:i') : '';
        $this->link = (string) $a->link_url;
        $this->dismissible = $a->dismissible;
        $this->notify = $a->notify;
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->editing = false;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->allow('announcements.manage');
        $this->validate([
            'title.*' => 'nullable|string|max:160', 'body.*' => 'nullable|string|max:600',
            'level' => 'required|in:'.implode(',', Announcement::LEVELS), 'audience' => 'required|in:all,departments',
            'departmentIds' => 'array', 'departmentIds.*' => 'exists:departments,id',
            'starts' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/'], 'ends' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/'],
            'link' => 'nullable|string|max:300',
        ], [], ['link' => __('announcements.admin.link'), 'starts' => __('announcements.admin.starts'), 'ends' => __('announcements.admin.ends')]);

        $title = array_filter(array_map(fn ($v) => trim((string) $v), $this->title), fn ($v) => $v !== '');
        if ($title === []) {
            $this->addError('title.'.($this->locales()[0] ?? 'en'), __('announcements.admin.title_required'));

            return;
        }
        if ($this->audience === Announcement::DEPARTMENTS && $this->departmentIds === []) {
            $this->addError('departmentIds', __('announcements.admin.departments_required'));

            return;
        }
        if (trim($this->link) !== '' && Announcement::safeUrl($this->link) === null) {
            $this->addError('link', __('announcements.admin.link_invalid'));

            return;
        }
        $starts = $this->starts !== '' ? Zone::utc(substr($this->starts, 0, 10), substr($this->starts, 11, 5)) : null;
        $ends = $this->ends !== '' ? Zone::utc(substr($this->ends, 0, 10), substr($this->ends, 11, 5)) : null;
        if ($ends && ($starts ?? now())->greaterThanOrEqualTo($ends)) {
            $this->addError('ends', __('announcements.admin.ends_after'));

            return;
        }

        $a = $this->editId ? Announcement::findOrFail($this->editId) : new Announcement(['created_by' => auth()->id()]);
        $a->fill([
            'title' => $title, 'body' => array_filter(array_map(fn ($v) => trim((string) $v), $this->body), fn ($v) => $v !== '') ?: null,
            'level' => $this->level, 'audience' => $this->audience, 'link_url' => Announcement::safeUrl($this->link), 'dismissible' => $this->dismissible,
            'notify' => $this->notify, 'starts_at' => $starts, 'ends_at' => $ends,
        ]);
        $isNew = ! $a->exists;
        $a->save();
        $a->departments()->sync($this->audience === Announcement::DEPARTMENTS ? array_map('intval', $this->departmentIds) : []);
        Audit::log($isNew ? 'announcement.created' : 'announcement.updated', null, ['announcement' => $a->id, 'level' => $a->level, 'audience' => $a->audience]);
        $this->notify(__('announcements.admin.saved'));
        $this->cancel();
    }

    public function endNow(int $id): void
    {
        $this->allow('announcements.manage');
        $a = Announcement::findOrFail($id);
        $a->update(['ends_at' => now()]);
        Audit::log('announcement.ended', null, ['announcement' => $a->id]);
        $this->notify(__('announcements.admin.ended'));
    }

    public function remove(int $id): void
    {
        $this->allow('announcements.manage');
        Announcement::findOrFail($id)->delete();
        Audit::log('announcement.deleted', null, ['announcement' => $id]);
        $this->notify(__('announcements.admin.deleted'));
    }

    private function resetForm(): void
    {
        $this->resetErrorBag();
        $this->editId = null;
        $this->title = $this->body = array_fill_keys($this->locales(), '');
        $this->level = 'info';
        $this->audience = 'all';
        $this->departmentIds = [];
        $this->starts = $this->ends = $this->link = '';
        $this->dismissible = true;
        $this->notify = false;
    }

    public function render()
    {
        $this->allow('announcements.manage');
        $all = Announcement::with('departments:id,name')->orderByDesc('created_at')->limit(200)->get();

        return view('livewire.admin.announcements', [
            'locales' => $this->locales(), 'departments' => Department::orderBy('name')->get(['id', 'key', 'name']),
            'live' => $all->filter(fn ($a) => $a->state() === 'live'), 'scheduled' => $all->filter(fn ($a) => $a->state() === 'scheduled'),
            'past' => $all->filter(fn ($a) => $a->state() === 'past')->take(20),
        ])->title(__('announcements.admin.title'));
    }
}
