<?php

namespace App\Livewire\Admin;

use App\Auth\Permissions;
use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Livewire\Admin\Concerns\HasTranslatableNames;
use App\Livewire\Admin\Concerns\ValidatesAdminForms;
use App\Models\HubApp;
use App\Modules\Module;
use App\Modules\ModuleRegistry;
use App\Services\Audit;
use App\Support\IconCatalog;
use App\Support\Icons;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The tiles on the Hub's home page: where they lead, who sees them and in which order.
 * Link tiles open another app, "coming soon" tiles are placeholders, native tiles open a module of the Hub.
 */
class Apps extends Component
{
    use AuthorizesAdmin, HasTranslatableNames, ValidatesAdminForms;

    public bool $editing = false;

    /** null while creating. */
    #[Locked]
    public ?int $editId = null;

    public string $kind = 'link';

    public string $key = '';

    /** @var array<string, string> */
    public array $names = [];

    /** @var array<string, string> */
    public array $descriptions = [];

    public string $icon = Icons::DEFAULT_TILE;

    public string $iconQuery = '';

    public bool $customColor = false;

    public string $color = '#F08A24';

    public string $url = '';

    public string $openIn = 'blank';

    public string $visibility = 'auth';

    public string $permission = '';

    public bool $enabled = true;

    // ── Editor ───────────────────────────────────────────────────────────────────────

    public function create(): void
    {
        $this->allow('apps.manage');
        $this->resetEditor();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->allow('apps.manage');
        $app = HubApp::findOrFail($id);

        $this->resetEditor();
        $this->editId = $app->id;
        $this->kind = $app->kind;
        $this->key = $app->key;
        $this->names = $this->textsFrom($app->name);
        $this->descriptions = $this->textsFrom($app->description);
        $this->icon = Icons::canonical($app->icon) ?? Icons::DEFAULT_TILE;
        $this->customColor = filled($app->color);
        $this->color = $app->color ?: '#F08A24';
        $this->url = (string) $app->url;
        $this->openIn = $app->open_in;
        $this->visibility = $app->visibility;
        $this->permission = (string) $app->permission;
        $this->enabled = $app->is_enabled;
        $this->editing = true;
    }

    public function close(): void
    {
        $this->editing = false;
        $this->resetEditor();
    }

    public function pickIcon(string $name): void
    {
        $this->allow('apps.manage');
        if (IconCatalog::exists($name)) {
            $this->icon = $name;
        }
    }

    public function save(): void
    {
        $this->allow('apps.manage');
        $app = $this->editId ? HubApp::findOrFail($this->editId) : new HubApp;
        $kind = $this->kindFor($app);

        $names = $this->packTexts($this->names);
        if ($names === []) {
            $this->addError('names', __('directory.validation.name_needed'));

            return;
        }
        if (! $app->exists && $kind !== 'native' && $this->key === '') {
            $this->key = $this->uniqueKey($this->keyFrom($names), fn ($k) => HubApp::where('key', $k)->exists());
        }

        $nativeKeys = array_keys($this->nativeModules($app));
        $this->validate([
            'kind' => ['required', Rule::in(HubApp::KINDS)],
            'key' => $app->exists ? 'nullable' : match ($kind) {
                'native' => ['required', Rule::in($nativeKeys)],
                default => ['required', 'regex:/^[a-z0-9_-]+$/', 'max:60', 'unique:apps,key'],
            },
            'icon' => ['required', Rule::in(IconCatalog::all())],
            'color' => $this->customColor ? ['required', 'regex:/^#[0-9a-fA-F]{6}$/'] : 'nullable',
            'url' => $kind === 'link' ? ['required', 'max:500', 'regex:~^(https?://|/)~i'] : 'nullable',
            'openIn' => ['required', Rule::in(['blank', 'self'])],
            'visibility' => ['required', Rule::in(HubApp::VISIBILITY)],
            'permission' => $this->visibility === 'permission' ? ['required', Rule::in(Permissions::all())] : 'nullable',
        ], $this->formMessages(), [
            'key' => __('admin.departments.key'), 'icon' => __('directory.apps.icon'), 'color' => __('admin.departments.color'),
            'url' => 'URL', 'permission' => __('directory.apps.permission'), 'visibility' => __('directory.apps.visibility'),
        ]);

        $values = [
            'kind' => $kind,
            'name' => $names,
            'description' => $this->packTexts($this->descriptions) ?: null,
            'icon' => $this->icon,
            'color' => $this->customColor ? strtoupper($this->color) : null,
            'url' => $kind === 'link' ? trim($this->url) : null,
            'open_in' => $this->openIn,
            'visibility' => $this->visibility,
            'permission' => $this->visibility === 'permission' ? $this->permission : null,
            'is_enabled' => $this->enabled,
        ];
        $before = $app->exists ? $app->only(array_keys($values)) : null;

        if ($app->exists) {
            $app->update($values);
        } else {
            $app = HubApp::create($values + ['key' => $this->key, 'sort_order' => (int) HubApp::max('sort_order') + 1]);
        }

        Audit::log($before ? 'app.updated' : 'app.created', $app, $before
            ? ['key' => $app->key, 'before' => $before, 'after' => $values]
            : ['key' => $app->key, 'kind' => $app->kind, 'visibility' => $app->visibility]);

        $this->notify(__('directory.apps.saved', ['name' => $app->label()]));
        $this->close();
    }

    public function delete(): void
    {
        $this->allow('apps.manage');
        $app = HubApp::findOrFail($this->editId);
        $name = $app->label();

        Audit::log('app.deleted', $app, ['key' => $app->key, 'kind' => $app->kind, 'name' => $app->name]);
        $app->delete();

        $this->notify(__('directory.apps.deleted', ['name' => $name]));
        $this->close();
    }

    /** The switch in the list. */
    public function toggle(int $id): void
    {
        $this->allow('apps.manage');
        $app = HubApp::findOrFail($id);
        $app->update(['is_enabled' => ! $app->is_enabled]);

        Audit::log($app->is_enabled ? 'app.enabled' : 'app.disabled', $app, ['key' => $app->key]);
    }

    // ── Order ────────────────────────────────────────────────────────────────────────

    public function reorder(int $id, int $position): void
    {
        $this->allow('apps.manage');
        $ids = HubApp::orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        abort_unless(in_array($id, $ids, true), 404);

        $ids = array_values(array_diff($ids, [$id]));
        array_splice($ids, max(0, min($position, count($ids))), 0, [$id]);
        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $appId) {
                HubApp::whereKey($appId)->update(['sort_order' => $i + 1]);
            }
        });
        Audit::log('app.reordered', null, ['order' => HubApp::orderBy('sort_order')->pluck('key')->all()]);
    }

    public function move(int $id, string $direction): void
    {
        $this->allow('apps.manage');
        $ids = HubApp::orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        $index = array_search($id, $ids, true);
        abort_if($index === false, 404);

        $this->reorder($id, $direction === 'up' ? max(0, $index - 1) : min(count($ids) - 1, $index + 1));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    /**
     * Modules a native tile can open, that have a page and no tile yet (or the one being edited).
     *
     * @return array<string, Module>
     */
    private function nativeModules(HubApp $current): array
    {
        $used = HubApp::where('kind', 'native')->when($current->exists, fn ($q) => $q->whereKeyNot($current->id))->pluck('key')->all();

        return collect(app(ModuleRegistry::class)->all())
            ->filter(fn ($m) => $m->key() !== 'core' && $m->homeRoute() !== null && ! in_array($m->key(), $used, true))
            ->all();
    }

    /** A tile for a module stays one, and no other tile turns into one; "coming soon" and "link" may turn into each other. */
    private function kindFor(HubApp $app): string
    {
        return $app->exists && ($app->kind === 'native' || $this->kind === 'native') ? $app->kind : $this->kind;
    }

    private function resetEditor(): void
    {
        $this->reset(['editId', 'key', 'iconQuery', 'url', 'permission']);
        $this->kind = 'link';
        $this->icon = Icons::DEFAULT_TILE;
        $this->customColor = false;
        $this->color = '#F08A24';
        $this->openIn = 'blank';
        $this->visibility = 'auth';
        $this->enabled = true;
        $this->names = $this->emptyTexts();
        $this->descriptions = $this->emptyTexts();
        $this->resetErrorBag();
    }

    /** The tile as it is being edited, built in memory, for the live preview. */
    private function preview(): HubApp
    {
        $kind = $this->kindFor($this->editId ? (HubApp::find($this->editId) ?? new HubApp) : new HubApp);

        return new HubApp([
            'key' => $this->key, 'kind' => $kind, 'name' => $this->packTexts($this->names) ?: ['en' => '…'],
            'description' => $this->packTexts($this->descriptions) ?: null, 'icon' => IconCatalog::exists($this->icon) ? $this->icon : Icons::DEFAULT_TILE,
            'color' => $this->customColor && preg_match('/^#[0-9a-fA-F]{6}$/', $this->color) ? $this->color : null,
            'url' => $this->url, 'open_in' => $this->openIn, 'visibility' => $this->visibility, 'permission' => $this->permission, 'is_enabled' => $this->enabled,
        ]);
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('apps.manage'), 403);

        $current = $this->editId ? HubApp::find($this->editId) : new HubApp;

        return view('livewire.admin.apps', [
            'apps' => HubApp::orderBy('sort_order')->orderBy('id')->get(),
            'languages' => $this->languages(),
            'preview' => $this->editing ? $this->preview() : null,
            'iconResults' => $this->editing ? IconCatalog::search($this->iconQuery) : [],
            'nativeModules' => $this->editing ? $this->nativeModules($current) : [],
            'permissions' => Permissions::groups(),
            'kinds' => HubApp::KINDS,
        ])->title(__('admin.nav.apps'));
    }
}
