<?php

namespace App\Livewire\Assets;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetDeadline;
use App\Models\AssetLoan;
use App\Services\Assets\Equipment;
use App\Services\Rooms\Zone;
use Livewire\Component;

/** "Equipment now" on the home page: how many of each kind are free, and what the person has themselves. */
class NowWidget extends Component
{
    public function render(Equipment $equipment)
    {
        $me = auth()->user();
        if (! $equipment->canView($me)) {
            return '<div></div>';
        }

        $assets = Asset::active()->with('openLoan')->get();
        $rows = AssetCategory::orderBy('sort_order')->orderBy('id')->get()->map(function (AssetCategory $c) use ($assets) {
            $mine = $assets->where('category_id', $c->id);

            return ['category' => $c, 'total' => $mine->count(), 'free' => $mine->filter(fn ($a) => ! $a->openLoan && ! $a->isOutOfService())->count()];
        })->filter(fn ($r) => $r['total'] > 0)->values();

        return view('livewire.assets.now-widget', [
            'rows' => $rows,
            'mine' => AssetLoan::open()->where('user_id', $me->id)->with('asset')->orderBy('taken_at')->limit(5)->get(),
            // For the people who run the catalogue: insurance, KTEO and services that are overdue or within a month.
            'attention' => $equipment->canManage($me)
                ? AssetDeadline::whereHas('asset', fn ($q) => $q->where('is_active', true))->where('due_on', '<=', Zone::now()->addDays(30)->format('Y-m-d'))->count() : 0,
            'poll' => live_poll(),
        ]);
    }
}
