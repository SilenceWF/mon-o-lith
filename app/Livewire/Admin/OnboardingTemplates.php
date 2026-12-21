<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Models\AssetCategory;
use App\Models\Department;
use App\Models\OnboardingStep;
use App\Models\OnboardingTemplate;
use App\Models\Role;
use App\Models\Room;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** What new starters need: a template per department (or for everybody), written as a list of steps. See docs/ONBOARDING.md. */
class OnboardingTemplates extends Component
{
    use AuthorizesAdmin;

    public const MAX_TEMPLATES = 60;

    public const MAX_STEPS = 40;

    public bool $editing = false;

    #[Locked]
    public ?int $editId = null;

    /** @var array<string, string> by language */
    public array $name = [];

    public string $departmentId = '';

    /** @var array<int, array<string, mixed>> */
    public array $steps = [];

    public function mount(): void
    {
        $this->allow('onboarding.manage');
    }

    /** @return string[] */
    private function locales(): array
    {
        return array_values((array) setting('locales', ['el', 'en']));
    }

    private function blankStep(): array
    {
        $by = array_fill_keys($this->locales(), '');

        return ['title' => $by, 'detail' => $by, 'owner' => 'starter', 'owner_role' => '', 'kind' => 'task', 'category' => '', 'room' => '', 'time' => '10:00', 'minutes' => 60, 'day' => 0, 'url' => ''];
    }

    public function create(): void
    {
        $this->allow('onboarding.manage');
        $this->resetErrorBag();
        $this->editId = null;
        $this->name = array_fill_keys($this->locales(), '');
        $this->departmentId = '';
        $this->steps = [$this->blankStep()];
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->allow('onboarding.manage');
        $this->resetErrorBag();
        $t = OnboardingTemplate::with('steps')->findOrFail($id);
        $this->editId = $t->id;
        $this->name = collect($this->locales())->mapWithKeys(fn ($l) => [$l => (string) ($t->name[$l] ?? '')])->all();
        $this->departmentId = (string) ($t->department_id ?? '');
        $this->steps = $t->steps->map(function (OnboardingStep $s) {
            $by = fn (?array $v) => collect($this->locales())->mapWithKeys(fn ($l) => [$l => (string) ($v[$l] ?? '')])->all();

            return ['title' => $by($s->title), 'detail' => $by($s->detail), 'owner' => $s->owner, 'owner_role' => (string) $s->owner_role, 'kind' => $s->kind,
                'category' => (string) ($s->asset_category_id ?? ''), 'room' => (string) ($s->room_id ?? ''), 'time' => (string) ($s->room_time ?: '10:00'),
                'minutes' => (int) ($s->room_minutes ?: 60), 'day' => (int) $s->day_offset, 'url' => (string) $s->url];
        })->all() ?: [$this->blankStep()];
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->editing = false;
        $this->resetErrorBag();
    }

    public function addStep(): void
    {
        $this->allow('onboarding.manage');
        if (count($this->steps) < self::MAX_STEPS) {
            $this->steps[] = $this->blankStep();
        }
    }

    public function removeStep(int $i): void
    {
        $this->allow('onboarding.manage');
        unset($this->steps[$i]);
        $this->steps = array_values($this->steps);
    }

    public function moveStep(int $i, string $direction): void
    {
        $this->allow('onboarding.manage');
        $j = $direction === 'up' ? $i - 1 : $i + 1;
        if (isset($this->steps[$i], $this->steps[$j])) {
            [$this->steps[$i], $this->steps[$j]] = [$this->steps[$j], $this->steps[$i]];
        }
    }

    public function save(): void
    {
        $this->allow('onboarding.manage');
        $rules = [
            'name.*' => 'nullable|string|max:120', 'departmentId' => 'nullable|exists:departments,id',
            'steps' => 'required|array|min:1|max:'.self::MAX_STEPS,
            'steps.*.title.*' => 'nullable|string|max:160', 'steps.*.detail.*' => 'nullable|string|max:600',
            'steps.*.owner' => 'required|in:'.implode(',', OnboardingStep::OWNERS), 'steps.*.owner_role' => 'nullable|string|max:60',
            'steps.*.kind' => 'required|in:'.implode(',', OnboardingStep::KINDS),
            'steps.*.category' => 'nullable|exists:asset_categories,id', 'steps.*.room' => 'nullable|exists:rooms,id',
            'steps.*.time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'steps.*.minutes' => 'nullable|integer|min:15|max:480',
            'steps.*.day' => 'required|integer|min:-365|max:365', 'steps.*.url' => 'nullable|string|max:300',
        ];
        $this->validate($rules, [], ['steps.*.day' => __('onboarding.admin.day'), 'steps.*.url' => __('onboarding.admin.url'), 'steps.*.minutes' => __('onboarding.admin.minutes'), 'steps.*.time' => __('onboarding.admin.time')]);

        $clean = fn (array $v) => array_filter(array_map(fn ($x) => trim((string) $x), $v), fn ($x) => $x !== '');
        $name = $clean($this->name);
        if ($name === []) {
            $this->addError('name.'.($this->locales()[0] ?? 'en'), __('onboarding.admin.name_required'));

            return;
        }
        $roleKeys = Role::pluck('key')->all();
        foreach ($this->steps as $i => $s) {
            if ($clean($s['title']) === []) {
                $this->addError("steps.$i.title.".($this->locales()[0] ?? 'en'), __('onboarding.admin.title_required'));

                return;
            }
            if ($s['owner'] === 'role' && ! in_array((string) $s['owner_role'], $roleKeys, true)) {
                $this->addError("steps.$i.owner_role", __('onboarding.admin.role_unknown'));

                return;
            }
            if ($s['kind'] === 'equipment' && blank($s['category'])) {
                $this->addError("steps.$i.category", __('onboarding.admin.category_required'));

                return;
            }
            if (trim((string) $s['url']) !== '' && ! preg_match('~^https://[^\s]{3,290}$~', trim((string) $s['url']))) {
                $this->addError("steps.$i.url", __('onboarding.admin.url_invalid'));

                return;
            }
        }
        if (! $this->editId && OnboardingTemplate::count() >= self::MAX_TEMPLATES) {
            $this->addError('name.'.($this->locales()[0] ?? 'en'), __('onboarding.admin.too_many', ['max' => self::MAX_TEMPLATES]));

            return;
        }

        DB::transaction(function () use ($clean, $name) {
            $t = $this->editId ? OnboardingTemplate::findOrFail($this->editId) : new OnboardingTemplate;
            $t->fill(['name' => $name, 'department_id' => $this->departmentId !== '' ? (int) $this->departmentId : null])->save();
            $t->steps()->delete();
            foreach (array_values($this->steps) as $n => $s) {
                $kind = $s['kind'];
                OnboardingStep::create([
                    'template_id' => $t->id, 'sort' => $n + 1, 'title' => $clean($s['title']), 'detail' => $clean($s['detail']) ?: null,
                    'owner' => $s['owner'], 'owner_role' => $s['owner'] === 'role' ? $s['owner_role'] : null, 'kind' => $kind,
                    'asset_category_id' => $kind === 'equipment' ? (int) $s['category'] : null, 'room_id' => $kind === 'room' && filled($s['room']) ? (int) $s['room'] : null,
                    'room_time' => $kind === 'room' ? ($s['time'] ?: '10:00') : null, 'room_minutes' => $kind === 'room' ? (int) ($s['minutes'] ?: 60) : null,
                    'day_offset' => (int) $s['day'], 'url' => trim((string) $s['url']) ?: null,
                ]);
            }
            Audit::log($this->editId ? 'onboarding.template_updated' : 'onboarding.template_created', $t, ['steps' => count($this->steps)]);
        });
        $this->editing = false;
        $this->notify(__('onboarding.admin.saved'));
    }

    public function remove(int $id): void
    {
        $this->allow('onboarding.manage');
        $t = OnboardingTemplate::findOrFail($id);
        Audit::log('onboarding.template_deleted', $t);
        $t->delete();
        $this->notify(__('onboarding.admin.deleted'));
    }

    public function render()
    {
        $this->allow('onboarding.manage');

        return view('livewire.admin.onboarding-templates', [
            'templates' => OnboardingTemplate::with('department', 'steps')->orderByRaw('department_id is not null')->orderBy('id')->get(),
            'departments' => Department::orderBy('sort_order')->get(), 'locales' => $this->locales(),
            'roles' => Role::orderBy('key')->get(), 'categories' => AssetCategory::orderBy('sort_order')->get(), 'rooms' => Room::orderBy('id')->get(),
        ])->title(__('onboarding.admin.title'));
    }
}
