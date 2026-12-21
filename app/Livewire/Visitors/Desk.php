<?php

namespace App\Livewire\Visitors;

use App\Livewire\Visitors\Concerns\EditsVisitors;
use App\Models\Visitor;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Briefing;
use App\Services\Visitors\Invitations;
use App\Services\Visitors\Visitors;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The front desk: who is expected on a day, who is on site now. One tap checks someone in (and tells their host) or out. */
class Desk extends Component
{
    use EditsVisitors;

    #[Url(except: '')]
    public string $day = '';

    public string $find = '';

    /** The visit just found by a scan or a typed code. */
    #[Locked]
    public ?int $highlight = null;

    public function mount(): void
    {
        abort_unless(app(Visitors::class)->isFrontDesk(auth()->user()), 403);
        $this->normaliseDay();
    }

    /** A scanner types the ticket address (or someone types the short code): jump to that visit. */
    public function updatedFind(string $value): void
    {
        $visitor = app(Invitations::class)->lookup($value);
        if (! $visitor) {
            $this->highlight = null;

            return;
        }
        $this->find = '';
        if ($visitor->cancelled_at !== null) {
            $this->highlight = null;
            $this->dispatch('toast', text: __('visitors.desk.scan_cancelled', ['name' => $visitor->name]));

            return;
        }
        $this->day = $visitor->expected_on->format('Y-m-d');
        $this->highlight = $visitor->id;
        $this->dispatch('toast', text: __('visitors.desk.scan_found', ['name' => $visitor->name]));
    }

    public function go(string $when): void
    {
        $this->highlight = null;
        $this->normaliseDay();
        $date = CarbonImmutable::createFromFormat('Y-m-d', $this->day, Zone::tz());
        $this->day = match ($when) {
            'prev' => $date->subDay()->format('Y-m-d'),
            'next' => $date->addDay()->format('Y-m-d'),
            default => Zone::now()->format('Y-m-d'),
        };
    }

    public function arrived(int $id, ?string $badge = null): void
    {
        $visitor = app(Visitors::class)->checkIn(auth()->user(), Visitor::findOrFail($id), $badge);
        $this->highlight = null;
        $this->dispatch('toast', text: __('visitors.checked_in', ['name' => $visitor->name]));
    }

    public function left(int $id): void
    {
        $visitor = app(Visitors::class)->checkOut(auth()->user(), Visitor::findOrFail($id));
        $this->dispatch('toast', text: __('visitors.checked_out', ['name' => $visitor->name]));
    }

    /** The front desk gave the safety briefing in person. */
    public function briefed(int $id): void
    {
        abort_unless(app(Visitors::class)->isFrontDesk(auth()->user()), 403);
        $visitor = Visitor::findOrFail($id);
        abort_if($visitor->cancelled_at !== null, 404);
        app(Briefing::class)->acknowledge($visitor, 'desk');
        $this->dispatch('toast', text: __('visitors.briefing.marked'));
    }

    public function undo(int $id): void
    {
        app(Visitors::class)->undoCheckIn(auth()->user(), Visitor::findOrFail($id));
    }

    public function cancel(int $id): void
    {
        app(Visitors::class)->cancel(auth()->user(), Visitor::findOrFail($id));
        $this->dispatch('toast', text: __('visitors.cancelled'));
    }

    public function render(Visitors $visitors, Briefing $briefing)
    {
        abort_unless($visitors->isFrontDesk(auth()->user()), 403);
        $this->normaliseDay();

        $term = trim($this->find);
        $all = Visitor::onDay($this->day)->live()->with('host:id,name')->inDayOrder()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->orWhere('company', 'like', "%$term%")
                ->orWhereHas('host', fn ($h) => $h->where('name', 'like', "%$term%"))))->get();

        // A pass shows "from – until": the first day is not on the row being shown.
        $firsts = Visitor::whereIn('pass_id', $all->pluck('pass_id')->filter()->unique())->groupBy('pass_id')->selectRaw('pass_id, min(expected_on) as first_day')->pluck('first_day', 'pass_id');
        foreach ($all as $row) {
            if ($row->pass_id) {
                $row->setAttribute('pass_first', $firsts[$row->pass_id] ?? null);
            }
        }

        return view('livewire.visitors.desk', [
            'expected' => $all->filter(fn (Visitor $v) => $v->arrived_at === null)->values(),
            'onSite' => $all->filter(fn (Visitor $v) => $v->arrived_at !== null && $v->left_at === null)->values(),
            'gone' => $all->filter(fn (Visitor $v) => $v->left_at !== null)->values(),
            'isToday' => $this->day === Zone::now()->format('Y-m-d'), 'hosts' => $this->hostChoices(), 'invite' => $this->sheet ? $this->inviteInfo() : null,
            'briefing' => $briefing, 'dayLabel' => CarbonImmutable::createFromFormat('Y-m-d', $this->day, Zone::tz())->locale(app()->getLocale())->isoFormat('dddd D MMMM'),
        ])->title(__('visitors.desk.title'));
    }

    private function normaliseDay(): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->day) || ! checkdate((int) substr($this->day, 5, 2), (int) substr($this->day, 8, 2), (int) substr($this->day, 0, 4))) {
            $this->day = Zone::now()->format('Y-m-d');
        }
    }
}
