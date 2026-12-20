<?php

namespace App\Livewire\Assets;

use App\Models\Asset;
use App\Models\AssetDeadline;
use App\Services\Assets\Deadlines as DeadlineService;
use App\Services\Rooms\Zone;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Insurance, KTEO, services, licences and warranties of the equipment and vehicles: what is overdue, what is coming, what was renewed. */
class Deadlines extends Component
{
    /** all | overdue | soon */
    #[Url(except: 'all')]
    public string $show = 'all';

    public bool $sheet = false;

    #[Locked]
    public ?int $editId = null;

    public ?int $assetId = null;

    public string $kind = 'inspection';

    public string $title = '';

    public string $due = '';

    public string $notes = '';

    /** The deadline being renewed (its sheet is open). */
    #[Locked]
    public ?int $renewId = null;

    public string $renewDate = '';

    public function mount(): void
    {
        $this->allow();
        $this->show = in_array($this->show, ['all', 'overdue', 'soon'], true) ? $this->show : 'all';
    }

    private function allow(): void
    {
        abort_unless(app(DeadlineService::class)->can(auth()->user()), 403);
    }

    public function filter(string $show): void
    {
        $this->show = in_array($show, ['all', 'overdue', 'soon'], true) ? $show : 'all';
    }

    // ── Add and change ────────────────────────────────────────────────────────────────

    public function openSheet(?int $id = null, ?int $assetId = null): void
    {
        $this->allow();
        $this->resetErrorBag();
        $this->reset('editId', 'title', 'notes', 'renewId');
        $this->kind = 'inspection';
        $this->due = Zone::now()->addMonth()->format('Y-m-d');
        $this->assetId = $assetId ?? Asset::active()->orderBy('name')->value('id');
        if ($id) {
            $d = AssetDeadline::findOrFail($id);
            $this->editId = $d->id;
            $this->assetId = $d->asset_id;
            $this->kind = $d->kind;
            $this->title = (string) $d->title;
            $this->due = $d->due_on->format('Y-m-d');
            $this->notes = (string) $d->notes;
        }
        $this->sheet = true;
    }

    public function closeSheet(): void
    {
        $this->sheet = false;
        $this->renewId = null;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->allow();
        $data = $this->validate([
            'assetId' => ['required', 'integer', Rule::exists('assets', 'id')],
            'kind' => ['required', Rule::in(AssetDeadline::KINDS)],
            'title' => ['nullable', 'string', 'max:120'],
            'due' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], [], ['assetId' => __('assets.deadlines.fields.asset'), 'kind' => __('assets.deadlines.fields.kind'), 'due' => __('assets.deadlines.fields.due'), 'title' => __('assets.deadlines.fields.title')]);

        app(DeadlineService::class)->save(auth()->user(), [
            'asset_id' => $data['assetId'], 'kind' => $data['kind'], 'title' => $data['title'] ?? null, 'due_on' => $data['due'], 'notes' => $data['notes'] ?? null,
        ], $this->editId ? AssetDeadline::findOrFail($this->editId) : null);

        $this->dispatch('toast', text: __('assets.deadlines.saved'));
        $this->closeSheet();
    }

    public function remove(int $id): void
    {
        $this->allow();
        app(DeadlineService::class)->delete(auth()->user(), AssetDeadline::findOrFail($id));
        $this->dispatch('toast', text: __('assets.deadlines.removed'));
        $this->closeSheet();
    }

    // ── Renewed ───────────────────────────────────────────────────────────────────────

    public function openRenew(int $id): void
    {
        $this->allow();
        $this->resetErrorBag();
        $deadline = AssetDeadline::findOrFail($id);
        $this->renewId = $deadline->id;
        $this->renewDate = app(DeadlineService::class)->suggestedRenewal($deadline);
    }

    public function renew(): void
    {
        $this->allow();
        $this->validate(['renewDate' => ['required', 'date_format:Y-m-d', 'after:today']], [], ['renewDate' => __('assets.deadlines.fields.due')]);
        app(DeadlineService::class)->renew(auth()->user(), AssetDeadline::findOrFail($this->renewId), $this->renewDate);
        $this->dispatch('toast', text: __('assets.deadlines.renewed'));
        $this->renewId = null;
    }

    public function render()
    {
        $this->allow();
        $today = Zone::now()->format('Y-m-d');
        $all = AssetDeadline::with('asset.category')->whereHas('asset', fn ($q) => $q->where('is_active', true))->orderBy('due_on')->get();
        $counts = ['all' => $all->count(), 'overdue' => $all->filter(fn ($d) => $d->state($today) === 'overdue')->count(), 'soon' => $all->filter(fn ($d) => $d->state($today) !== 'ok')->count()];
        $list = match ($this->show) {
            'overdue' => $all->filter(fn ($d) => $d->state($today) === 'overdue'),
            'soon' => $all->filter(fn ($d) => $d->state($today) !== 'ok'),
            default => $all,
        };

        return view('livewire.assets.deadlines', [
            'list' => $list->values(), 'counts' => $counts, 'today' => $today,
            'assets' => $this->sheet ? Asset::active()->with('category')->orderBy('name')->get(['id', 'name', 'tag', 'category_id']) : collect(),
            'renewing' => $this->renewId ? AssetDeadline::with('asset')->find($this->renewId) : null,
        ])->title(__('assets.deadlines.title'));
    }
}
