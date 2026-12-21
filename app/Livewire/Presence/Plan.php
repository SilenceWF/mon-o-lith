<?php

namespace App\Livewire\Presence;

use App\Models\Presence as Row;
use App\Services\Presence\Presence;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Livewire\Component;

/** "Where I work": the person's own answers for today and the next two weeks. */
class Plan extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->can('presence.use'), 403);
    }

    public function choose(string $day, string $status, Presence $presence): void
    {
        abort_unless(auth()->user()?->can('presence.use'), 403);
        $presence->toggle(auth()->user(), $day, $status);
    }

    public function clearAll(Presence $presence): void
    {
        abort_unless(auth()->user()?->can('presence.use'), 403);
        $presence->clear(auth()->user());
        $this->dispatch('toast', text: __('presence.cleared'));
    }

    public function render(Presence $presence)
    {
        abort_unless(auth()->user()?->can('presence.use'), 403);
        $plan = $presence->plan(auth()->user());
        $locale = app()->getLocale();
        $days = collect($presence->days())->map(function (string $day) use ($plan, $locale) {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $day, Zone::tz())->locale($locale);

            return ['day' => $day, 'label' => $date->isoFormat('dddd D MMMM'), 'today' => $day === Presence::today(), 'weekend' => $date->isWeekend(), 'status' => $plan[$day] ?? null];
        });

        return view('livewire.presence.plan', ['days' => $days, 'statuses' => Row::STATUSES, 'any' => $plan !== []])->title(__('presence.title'));
    }
}
