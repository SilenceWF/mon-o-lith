<?php

namespace App\Livewire\Assets\Concerns;

use App\Models\AssetLoan;
use App\Services\Assets\AssetException;
use App\Services\Assets\Equipment;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Locked;

/** The "give it back" sheet, shared by the overview and "My items". The loan id comes from the browser, so it is only ever looked up and re-checked. */
trait ReturnsItems
{
    #[Locked]
    public ?int $returnLoanId = null;

    public string $returnFuel = '';

    public string $returnNote = '';

    /** @var string[] */
    public array $returnProblems = [];

    public function startReturn(int $loanId): void
    {
        $me = auth()->user();
        $loan = AssetLoan::open()->with('asset.category')->find($loanId);
        if (! $loan || ! app(Equipment::class)->canReturn($me, $loan)) {
            $this->dispatch('toast', text: __('assets.errors.not_allowed'));

            return;
        }
        $this->reset('returnFuel', 'returnNote', 'returnProblems');
        $this->returnLoanId = $loan->id;
    }

    public function confirmReturn(): void
    {
        $me = auth()->user();
        $loan = $this->returnLoanId ? AssetLoan::with('asset.category')->find($this->returnLoanId) : null;
        if (! $me || ! $loan) {
            $this->closeReturn();

            return;
        }
        $this->returnProblems = [];
        try {
            app(Equipment::class)->giveBack($me, $loan, ['fuel' => $this->returnFuel, 'note' => $this->returnNote]);
        } catch (AssetException $e) {
            $this->returnProblems = $e->messages;

            return;
        } catch (AuthorizationException) {
            $this->returnProblems = [__('assets.errors.not_allowed')];

            return;
        }

        $this->closeReturn();
        $this->dispatch('toast', text: __('assets.toast.returned', ['name' => $loan->asset->name]));
    }

    public function closeReturn(): void
    {
        $this->reset('returnLoanId', 'returnFuel', 'returnNote', 'returnProblems');
    }
}
