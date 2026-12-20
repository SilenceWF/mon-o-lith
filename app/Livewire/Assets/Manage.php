<?php

namespace App\Livewire\Assets;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Department;
use App\Services\Assets\Equipment;
use App\Services\Audit;
use App\Support\Icons;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Catalogue of equipment and vehicles: categories and items. Nothing is deleted (items keep their history); items are retired instead. */
class Manage extends Component
{
    public string $tab = 'items';

    // Item form
    public bool $assetForm = false;

    #[Locked]
    public ?int $assetId = null;

    public string $aName = '';

    public string $aTag = '';

    public string $aNotes = '';

    public ?int $aCategory = null;

    public ?int $aDepartment = null;

    public bool $aOut = false;

    public string $aOutNote = '';

    public bool $aActive = true;

    // Category form
    public bool $categoryForm = false;

    #[Locked]
    public ?int $categoryId = null;

    public string $cKey = '';

    /** @var array<string, string> */
    public array $cName = [];

    public string $cIcon = 'bx-laptop';

    public string $cKind = 'equipment';

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'categories' ? 'categories' : 'items';
    }

    private function authorise(): void
    {
        abort_unless(app(Equipment::class)->canManage(auth()->user()), 403);
    }

    // ── Items ─────────────────────────────────────────────────────────────────────────

    public function newAsset(): void
    {
        $this->authorise();
        $this->resetAssetForm();
        $this->aCategory = AssetCategory::orderBy('sort_order')->value('id');
        $this->assetForm = true;
    }

    public function editAsset(int $id): void
    {
        $this->authorise();
        $asset = Asset::findOrFail($id);
        $this->resetAssetForm();
        $this->assetId = $asset->id;
        $this->aName = $asset->name;
        $this->aTag = (string) $asset->tag;
        $this->aNotes = (string) $asset->notes;
        $this->aCategory = $asset->category_id;
        $this->aDepartment = $asset->department_id;
        $this->aOut = $asset->isOutOfService();
        $this->aOutNote = (string) $asset->out_of_service_note;
        $this->aActive = $asset->is_active;
        $this->assetForm = true;
    }

    public function saveAsset(): void
    {
        $this->authorise();
        $asset = $this->assetId ? Asset::findOrFail($this->assetId) : null;
        $this->validate([
            'aName' => ['required', 'string', 'max:120'],
            'aTag' => ['nullable', 'string', 'max:40', Rule::unique('assets', 'tag')->ignore($asset?->id)],
            'aNotes' => ['nullable', 'string', 'max:2000'],
            'aCategory' => ['required', 'integer', 'exists:asset_categories,id'],
            'aDepartment' => ['nullable', 'integer', 'exists:departments,id'],
            'aOutNote' => ['nullable', 'string', 'max:200'],
        ], [], [
            'aName' => __('assets.manage.name'), 'aTag' => __('assets.manage.tag'), 'aNotes' => __('assets.manage.notes'),
            'aCategory' => __('assets.manage.category'), 'aOutNote' => __('assets.manage.out_note'),
        ]);
        if ($asset && ! $this->aActive && $asset->openLoan()->exists()) {
            $this->addError('aActive', __('assets.manage.retire_out'));

            return;
        }

        $values = [
            'name' => trim($this->aName), 'tag' => trim($this->aTag) ?: null, 'notes' => trim($this->aNotes) ?: null,
            'category_id' => $this->aCategory, 'department_id' => $this->aDepartment, 'is_active' => $this->aActive,
            'out_of_service_at' => $this->aOut ? ($asset?->out_of_service_at ?? now()) : null,
            'out_of_service_note' => $this->aOut ? (trim($this->aOutNote) ?: null) : null,
        ];
        if ($asset) {
            $wasOut = $asset->isOutOfService();
            $wasActive = $asset->is_active;
            $asset->update($values);
            Audit::log('asset.updated', $asset, ['changed' => array_keys($asset->getChanges())]);
            if ($this->aOut !== $wasOut) {
                Audit::log($this->aOut ? 'asset.out_of_service' : 'asset.back_in_service', $asset, ['note' => $values['out_of_service_note']]);
            }
            if ($this->aActive !== $wasActive) {
                Audit::log($this->aActive ? 'asset.restored' : 'asset.retired', $asset);
            }
        } else {
            $asset = Asset::create($values + ['sort_order' => (int) Asset::max('sort_order') + 1]);
            Audit::log('asset.created', $asset, ['category' => $asset->category_id]);
        }

        $this->closeAsset();
        $this->dispatch('toast', text: __('assets.manage.saved'));
    }

    public function closeAsset(): void
    {
        $this->resetAssetForm();
        $this->assetForm = false;
    }

    private function resetAssetForm(): void
    {
        $this->reset('assetId', 'aName', 'aTag', 'aNotes', 'aCategory', 'aDepartment', 'aOut', 'aOutNote');
        $this->aActive = true;
        $this->resetErrorBag();
    }

    // ── Categories ────────────────────────────────────────────────────────────────────

    public function newCategory(): void
    {
        $this->authorise();
        $this->resetCategoryForm();
        $this->categoryForm = true;
    }

    public function editCategory(int $id): void
    {
        $this->authorise();
        $category = AssetCategory::findOrFail($id);
        $this->resetCategoryForm();
        $this->categoryId = $category->id;
        $this->cKey = $category->key;
        $this->cName = array_merge($this->cName, (array) $category->name);
        $this->cIcon = $category->icon;
        $this->cKind = $category->kind;
        $this->categoryForm = true;
    }

    public function saveCategory(): void
    {
        $this->authorise();
        $category = $this->categoryId ? AssetCategory::findOrFail($this->categoryId) : null;
        $locales = ui_locales();
        $this->validate([
            'cKey' => $category ? [] : ['required', 'regex:/^[a-z0-9_-]{1,60}$/', Rule::unique('asset_categories', 'key')],
            'cName' => ['array'],
            'cName.'.($locales[0] ?? 'en') => ['required', 'string', 'max:80'],
            'cName.*' => ['nullable', 'string', 'max:80'],
            'cKind' => ['required', Rule::in(AssetCategory::KINDS)],
            'cIcon' => ['required', fn ($attribute, $value, $fail) => Icons::exists($value) ?: $fail(__('assets.manage.icon_unknown'))],
        ], [], ['cKey' => __('assets.manage.key'), 'cIcon' => __('assets.manage.icon'), 'cKind' => __('assets.manage.kind')]);

        $values = ['name' => array_filter(array_map('trim', $this->cName), fn ($n) => $n !== ''), 'icon' => Icons::canonical($this->cIcon), 'kind' => $this->cKind];
        if ($category) {
            $category->update($values);
        } else {
            $category = AssetCategory::create($values + ['key' => $this->cKey, 'sort_order' => (int) AssetCategory::max('sort_order') + 1]);
        }
        Audit::log('asset_category.saved', $category, ['key' => $category->key]);

        $this->closeCategory();
        $this->dispatch('toast', text: __('assets.manage.saved'));
    }

    public function closeCategory(): void
    {
        $this->resetCategoryForm();
        $this->categoryForm = false;
    }

    private function resetCategoryForm(): void
    {
        $this->reset('categoryId', 'cKey', 'cIcon', 'cKind');
        $this->cName = array_fill_keys(ui_locales(), '');
        $this->resetErrorBag();
    }

    public function mount(): void
    {
        $this->authorise();
        $this->cName = array_fill_keys(ui_locales(), '');
    }

    public function render()
    {
        $this->authorise();

        return view('livewire.assets.manage', [
            'assets' => Asset::with(['category', 'department:id,name', 'openLoan'])->orderByDesc('is_active')->orderBy('category_id')->orderBy('sort_order')->orderBy('name')->get(),
            'categories' => AssetCategory::withCount('assets')->orderBy('sort_order')->orderBy('id')->get(),
            'departments' => Department::orderBy('sort_order')->get(),
            'locales' => ui_locales(),
        ])->title(__('assets.nav.manage'));
    }
}
