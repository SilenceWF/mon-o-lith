<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Models\RoomArea;
use App\Models\Screen;
use App\Services\Audit;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Wall displays: a TV or tablet that turns through slides by itself (rooms now, today in the rooms, company announcements,
 * equipment). Each has its own link; handing out a new link stops the old one.
 */
class Screens extends Component
{
    use AuthorizesAdmin;

    public bool $editing = false;

    /** null while creating. */
    #[Locked]
    public ?int $editId = null;

    public string $name = '';

    /** @var string[] */
    public array $slides = ['rooms_now', 'rooms_today'];

    public int $seconds = 12;

    public ?int $areaId = null;

    public bool $showTitles = false;

    public string $locale = '';

    public bool $active = true;

    public function create(): void
    {
        $this->allow('settings.manage');
        $this->resetEditor();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->allow('settings.manage');
        $screen = Screen::findOrFail($id);
        $this->resetEditor();
        $this->editId = $screen->id;
        $this->name = $screen->name;
        $this->slides = $screen->slideKeys();
        $this->seconds = $screen->seconds;
        $this->areaId = $screen->area_id;
        $this->showTitles = $screen->show_titles;
        $this->locale = (string) $screen->locale;
        $this->active = $screen->is_active;
        $this->editing = true;
    }

    public function close(): void
    {
        $this->editing = false;
        $this->resetEditor();
    }

    public function save(): void
    {
        $this->allow('settings.manage');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slides' => ['required', 'array', 'min:1'], 'slides.*' => [Rule::in(Screen::SLIDES)],
            'seconds' => ['required', 'integer', 'min:'.Screen::MIN_SECONDS, 'max:'.Screen::MAX_SECONDS],
            'areaId' => ['nullable', 'integer', Rule::exists('room_areas', 'id')],
            'locale' => ['nullable', 'string', Rule::in(ui_locales())],
        ], [], ['name' => __('admin.screens.name'), 'slides' => __('admin.screens.slides'), 'seconds' => __('admin.screens.seconds')]);

        $fields = [
            'name' => trim($data['name']),
            // Always in the order the screen turns through them, whatever order they were ticked in.
            'slides' => array_values(array_intersect(Screen::SLIDES, $data['slides'])),
            'seconds' => $data['seconds'],
            'area_id' => $data['areaId'] ?: null,
            'show_titles' => $this->showTitles,
            'locale' => $data['locale'] ?: null,
            'is_active' => $this->active,
        ];

        if ($this->editId) {
            $screen = Screen::findOrFail($this->editId);
            $screen->update($fields);
            Audit::log('screen.updated', $screen, ['name' => $screen->name]);
        } else {
            $screen = Screen::create($fields);
            Audit::log('screen.created', $screen, ['name' => $screen->name]);
        }

        $this->notify(__('admin.screens.saved'));
        $this->close();
    }

    /** A new secret: the link that was handed out before stops working. */
    public function regenerate(int $id): void
    {
        $this->allow('settings.manage');
        $screen = Screen::findOrFail($id);
        $screen->regenerateSecret();
        Audit::log('screen.link_regenerated', $screen, ['name' => $screen->name]);
        $this->notify(__('admin.screens.link_regenerated'));
    }

    public function delete(int $id): void
    {
        $this->allow('settings.manage');
        $screen = Screen::findOrFail($id);
        Audit::log('screen.deleted', $screen, ['name' => $screen->name]);
        $screen->delete();
        $this->close();
        $this->notify(__('admin.screens.deleted'));
    }

    private function resetEditor(): void
    {
        $this->reset('editId', 'name', 'seconds', 'areaId', 'showTitles', 'locale');
        $this->slides = ['rooms_now', 'rooms_today'];
        $this->active = true;
        $this->resetErrorBag();
    }

    public function render()
    {
        $this->allow('settings.manage');

        return view('livewire.admin.screens', [
            'screens' => Screen::with('area:id,name')->orderBy('name')->get(),
            'areas' => RoomArea::orderBy('sort_order')->get(),
            'locales' => ui_locales(),
        ])->title(__('admin.screens.title'));
    }
}
