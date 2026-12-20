<?php

namespace App\Livewire\Assets;

use App\Livewire\Assets\Concerns\ReturnsItems;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetLoan;
use App\Models\User;
use App\Services\Assets\AssetException;
use App\Services\Assets\Equipment;
use App\Services\Rooms\Zone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Equipment and vehicles at a glance: how many are free, who has what, and the buttons to take or return. */
class Overview extends Component
{
    use ReturnsItems;

    #[Url]
    public string $category = '';

    #[Url]
    public bool $free = false;

    #[Url(as: 'q', except: '')]
    public string $q = '';

    /** Set by a QR sticker (/equipment/i/{code}): that item's take or return sheet opens at once. */
    #[Url(as: 'item', except: '')]
    public string $item = '';

    /** A line above the list when a scan could not do what it was meant to. */
    public ?string $scanNote = null;

    #[Locked]
    public ?int $takeId = null;

    public ?int $holderId = null;

    public string $purpose = '';

    public string $returnDate = '';

    public string $returnTime = '';

    public string $fuel = '';

    /** @var string[] */
    public array $problems = [];

    public function mount(Equipment $equipment): void
    {
        if ($this->item === '') {
            return;
        }
        $code = strtolower($this->item);
        $this->item = '';
        $me = auth()->user();
        $asset = $me && $equipment->canView($me) ? Asset::active()->with(['category', 'openLoan'])->where('code', $code)->first() : null;
        if (! $asset) {
            $this->scanNote = __('assets.scan.unknown');

            return;
        }
        $this->q = (string) ($asset->tag ?: $asset->name);
        if ($loan = $asset->openLoan) {
            if ($equipment->canReturn($me, $loan)) {
                $this->startReturn($loan->id);
            } else {
                $this->scanNote = __('assets.scan.taken', ['name' => $asset->name, 'holder' => $loan->holder?->name ?? '—']);
            }

            return;
        }
        if ($asset->isOutOfService()) {
            $this->scanNote = __('assets.scan.out', ['name' => $asset->name]);

            return;
        }
        if ($equipment->canTake($me, $asset)) {
            $this->startTake($asset->id);
        } else {
            $this->scanNote = __('assets.scan.cannot', ['name' => $asset->name]);
        }
    }

    public function pick(string $key): void
    {
        $this->category = $this->category === $key ? '' : $key;
    }

    public function startTake(int $assetId): void
    {
        $asset = Asset::active()->with(['category', 'openLoan'])->find($assetId);
        if (! $asset || ! app(Equipment::class)->canTake(auth()->user(), $asset)) {
            $this->dispatch('toast', text: __('assets.errors.not_allowed'));

            return;
        }
        if ($open = $asset->openLoan) {
            $this->dispatch('toast', text: __('assets.errors.taken', ['name' => $open->holder?->name ?? '—']));

            return;
        }
        $this->reset('holderId', 'purpose', 'returnDate', 'returnTime', 'fuel', 'problems');
        $this->takeId = $asset->id;
    }

    public function confirmTake(): void
    {
        $me = auth()->user();
        $asset = $this->takeId ? Asset::active()->with('category')->find($this->takeId) : null;
        if (! $me || ! $asset) {
            $this->closeTake();

            return;
        }
        $this->problems = [];
        try {
            $loan = app(Equipment::class)->take($me, $asset, [
                'user_id' => $this->holderId, 'purpose' => $this->purpose, 'return_date' => $this->returnDate, 'return_time' => $this->returnTime, 'fuel' => $this->fuel,
            ]);
        } catch (AssetException $e) {
            $this->problems = $e->messages;

            return;
        } catch (AuthorizationException) {
            $this->problems = [__('assets.errors.not_allowed')];

            return;
        }

        $this->closeTake();
        $this->dispatch('toast', text: $loan->user_id === $me->id
            ? __('assets.toast.taken', ['name' => $asset->name])
            : __('assets.toast.taken_for', ['name' => $asset->name, 'holder' => $loan->holder->name]));
    }

    public function closeTake(): void
    {
        $this->reset('takeId', 'holderId', 'purpose', 'returnDate', 'returnTime', 'fuel', 'problems');
    }

    public function render(Equipment $equipment)
    {
        $me = auth()->user();
        abort_unless($equipment->canView($me), 403);

        $categories = AssetCategory::orderBy('sort_order')->orderBy('id')->get();
        $assets = Asset::active()->with(['category', 'department:id,name', 'openLoan'])->orderBy('sort_order')->orderBy('name')->get()
            ->each(fn (Asset $a) => $a->setAttribute('state', $a->openLoan ? 'in_use' : ($a->isOutOfService() ? 'out' : 'available')));

        $summary = $categories->map(function (AssetCategory $c) use ($assets) {
            $mine = $assets->where('category_id', $c->id);

            return [
                'category' => $c, 'total' => $mine->count(), 'free' => $mine->where('state', 'available')->count(),
                'in_use' => $mine->where('state', 'in_use')->count(), 'out' => $mine->where('state', 'out')->count(),
            ];
        })->filter(fn ($s) => $s['total'] > 0)->values();

        $needle = Str::lower(trim($this->q));
        $shown = $assets
            ->when($this->category !== '', fn ($c) => $c->filter(fn (Asset $a) => $a->category->key === $this->category))
            ->when($this->free, fn ($c) => $c->filter(fn (Asset $a) => $a->state === 'available'))
            ->when($needle !== '', fn ($c) => $c->filter(fn (Asset $a) => str_contains(Str::lower($a->name.' '.$a->tag), $needle)))
            ->values();

        $take = $this->takeId ? $assets->firstWhere('id', $this->takeId) : null;
        $return = $this->returnLoanId ? AssetLoan::open()->with('asset.category', 'holder:id,name')->find($this->returnLoanId) : null;

        return view('livewire.assets.overview', [
            'summary' => $summary, 'shown' => $shown, 'me' => $me, 'equipment' => $equipment, 'take' => $take, 'return' => $return,
            'people' => $take && $equipment->canRecordFor($me, $take) ? User::where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'now' => Zone::now(),
        ])->title(__('assets.title'));
    }
}
