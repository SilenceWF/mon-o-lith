<?php

namespace App\Livewire\Assets;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Services\Assets\Equipment;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Every time something was taken and returned. For IT, managers and auditors. */
class History extends Component
{
    public const PER_PAGE = 25;

    #[Url]
    public ?int $item = null;

    #[Url]
    public string $person = '';

    #[Url]
    public bool $out = false;

    #[Url]
    public int $page = 1;

    public function updated(string $property): void
    {
        if (in_array($property, ['item', 'person', 'out'], true)) {
            $this->page = 1;
        }
    }

    public function step(int $direction): void
    {
        $this->page = max(1, $this->page + $direction);
    }

    public function render(Equipment $equipment)
    {
        abort_unless($equipment->canSeeHistory(auth()->user()), 403);

        $query = AssetLoan::query()->with(['asset.category', 'holder:id,name', 'recorder:id,name', 'returnRecorder:id,name'])
            ->when($this->item, fn ($q) => $q->where('asset_id', $this->item))
            ->when($this->out, fn ($q) => $q->open())
            ->when(trim($this->person) !== '', fn ($q) => $q->whereHas('holder', fn ($h) => $h->where('name', 'like', '%'.Str::of($this->person)->trim()->replace(['%', '_'], ['\\%', '\\_']).'%')))
            ->orderByDesc('taken_at');
        $rows = (clone $query)->skip(($this->page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)->get();

        return view('livewire.assets.history', [
            'loans' => $rows->take(self::PER_PAGE), 'hasMore' => $rows->count() > self::PER_PAGE,
            'items' => Asset::orderBy('name')->get(['id', 'name', 'tag']),
        ])->title(__('assets.nav.history'));
    }
}
