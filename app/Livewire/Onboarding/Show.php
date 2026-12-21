<?php

namespace App\Livewire\Onboarding;

use App\Models\Onboarding;
use App\Models\Role;
use App\Services\Onboarding\Onboardings;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Zone;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One new starter's checklist. */
class Show extends Component
{
    #[Locked]
    public int $onboardingId;

    public function mount(Onboarding $onboarding, Onboardings $onboardings): void
    {
        abort_unless($onboardings->canSee(auth()->user(), $onboarding->load('items')), 403);
        $this->onboardingId = $onboarding->id;
    }

    private function onboarding(Onboardings $onboardings): Onboarding
    {
        $onboarding = Onboarding::with('items.room', 'user', 'manager')->findOrFail($this->onboardingId);
        abort_unless($onboardings->canSee(auth()->user(), $onboarding), 403);

        return $onboarding;
    }

    public function tick(int $itemId, bool $done, Onboardings $onboardings): void
    {
        $item = $this->onboarding($onboardings)->items->firstWhere('id', $itemId);
        abort_unless($item, 404);
        $onboardings->tick(auth()->user(), $item, $done);
    }

    public function book(int $itemId, Onboardings $onboardings): void
    {
        $item = $this->onboarding($onboardings)->items->firstWhere('id', $itemId);
        abort_unless($item, 404);
        try {
            $booking = $onboardings->bookRoom(auth()->user(), $item);
            $this->dispatch('toast', text: __('onboarding.show.booked').': '.$booking->title);
        } catch (BookingException $e) {
            $this->dispatch('toast', text: $e->messages[0] ?? __('onboarding.errors.booked'));
        }
    }

    public function cancel(Onboardings $onboardings)
    {
        $onboarding = $this->onboarding($onboardings);
        $onboardings->cancel(auth()->user(), $onboarding);
        session()->flash('status', __('onboarding.show.cancelled'));

        return $this->redirectRoute('onboarding.index', navigate: true);
    }

    public function render(Onboardings $onboardings)
    {
        $o = $this->onboarding($onboardings);
        $me = auth()->user();
        $roles = Role::pluck('name', 'key');
        $items = $o->items->map(function ($item) use ($o, $onboardings, $me, $roles) {
            $item->setAttribute('is_done', $onboardings->isDone($item, $o));
            $item->setAttribute('is_auto', $onboardings->isAutomatic($item));
            $item->setAttribute('can_tick', $onboardings->canTick($me, $o, $item));
            $item->setAttribute('owner_name', match ($item->owner) {
                'starter' => $o->user_id === $me->id ? __('onboarding.owner.you') : $o->user->name,
                'manager' => $o->manager_id === $me->id ? __('onboarding.owner.you') : ($o->manager?->name ?? __('onboarding.show.no_manager')),
                default => loc($roles[$item->owner_role] ?? null) ?: (string) $item->owner_role,
            });

            return $item;
        });
        [$done, $total] = [$items->where('is_done', true)->count(), $items->count()];

        return view('livewire.onboarding.show', [
            'o' => $o, 'groups' => $items->groupBy(fn ($i) => $i->due_on->format('Y-m-d')), 'done' => $done, 'total' => $total,
            'manage' => $onboardings->canManage($me), 'today' => Zone::now()->format('Y-m-d'),
        ])->title(__('onboarding.title'));
    }
}
