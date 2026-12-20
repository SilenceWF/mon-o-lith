<?php

namespace App\Livewire\Assets;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Services\Assets\Equipment;
use App\Services\Assets\Qr;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Sticker sheets for the items: a QR code that opens the item on a phone, the name, and the tag. Printed from the browser. */
class Labels extends Component
{
    #[Url(as: 'category', except: '')]
    public string $category = '';

    #[Url(except: 'large')]
    public string $size = 'large';

    /** Ids switched off (everything is on until told otherwise). @var int[] */
    public array $off = [];

    public function mount(): void
    {
        abort_unless(app(Equipment::class)->canManage(auth()->user()), 403);
    }

    public function toggle(int $id): void
    {
        $this->off = in_array($id, $this->off, true) ? array_values(array_diff($this->off, [$id])) : [...$this->off, $id];
    }

    public function selectNone(array $ids): void
    {
        $this->off = array_values(array_unique(array_merge($this->off, array_map('intval', $ids))));
    }

    public function selectAll(): void
    {
        $this->off = [];
    }

    public function render(Qr $qr)
    {
        abort_unless(app(Equipment::class)->canManage(auth()->user()), 403);
        $this->size = in_array($this->size, ['large', 'small'], true) ? $this->size : 'large';

        $assets = Asset::active()->with('category')->when($this->category !== '', fn ($q) => $q->whereHas('category', fn ($c) => $c->where('key', $this->category)))
            ->orderBy('category_id')->orderBy('sort_order')->orderBy('name')->get();
        $shown = $assets->reject(fn (Asset $a) => in_array($a->id, $this->off, true))->values();

        return view('livewire.assets.labels', [
            'assets' => $assets,
            'qrReady' => $qr->available(),
            'labels' => $qr->available() ? $shown->map(fn (Asset $a) => ['asset' => $a, 'svg' => $qr->svg($a->scanUrl(), 280)]) : collect(),
            'categories' => AssetCategory::orderBy('sort_order')->orderBy('id')->get(),
        ])->title(__('assets.labels.title'));
    }
}
