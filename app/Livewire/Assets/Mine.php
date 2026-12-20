<?php

namespace App\Livewire\Assets;

use App\Livewire\Assets\Concerns\ReturnsItems;
use App\Models\AssetLoan;
use App\Services\Assets\Equipment;
use Livewire\Component;

/** What the signed-in person has right now, and what they had before. */
class Mine extends Component
{
    use ReturnsItems;

    public function render(Equipment $equipment)
    {
        $me = auth()->user();
        abort_unless($equipment->canView($me), 403);

        $base = AssetLoan::query()->where('user_id', $me->id)->with('asset.category');

        return view('livewire.assets.mine', [
            'open' => (clone $base)->open()->orderBy('taken_at')->get(),
            'past' => (clone $base)->whereNotNull('returned_at')->orderByDesc('returned_at')->limit(30)->get(),
            'return' => $this->returnLoanId ? AssetLoan::open()->with('asset.category', 'holder:id,name')->find($this->returnLoanId) : null,
        ])->title(__('assets.nav.mine'));
    }
}
