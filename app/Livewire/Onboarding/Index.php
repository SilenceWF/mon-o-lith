<?php

namespace App\Livewire\Onboarding;

use App\Models\User;
use App\Services\Onboarding\Onboardings;
use App\Services\Rooms\Zone;
use Livewire\Component;

/** New starters: what is waiting for me, and (for the people who run onboarding) every checklist and how to start one. */
class Index extends Component
{
    public bool $starting = false;

    public string $userId = '';

    public string $startDate = '';

    public string $managerId = '';

    public function mount(Onboardings $onboardings): void
    {
        $this->allowed($onboardings);
        if (request()->boolean('start') && $onboardings->canManage(auth()->user())) {
            $this->openStart($onboardings); // "new starter" from the ⌘K box
        }
    }

    private function allowed(Onboardings $onboardings): void
    {
        $me = auth()->user();
        abort_unless($me && ($me->can('onboarding.use') || $onboardings->canManage($me)), 403);
    }

    public function openStart(Onboardings $onboardings): void
    {
        abort_unless($onboardings->canManage(auth()->user()), 403);
        $this->reset('userId', 'managerId');
        $this->resetErrorBag();
        $this->startDate = Zone::now()->addDay()->format('Y-m-d');
        $this->starting = true;
    }

    public function closeStart(): void
    {
        $this->starting = false;
        $this->resetErrorBag();
    }

    public function start(Onboardings $onboardings)
    {
        $starter = User::whereNull('anonymised_at')->find((int) $this->userId);
        if (! $starter) {
            $this->addError('userId', __('onboarding.errors.person'));

            return null;
        }
        $onboarding = $onboardings->start(auth()->user(), $starter, $this->startDate, $this->managerId !== '' ? (int) $this->managerId : null);

        return $this->redirectRoute('onboarding.show', $onboarding, navigate: true);
    }

    public function render(Onboardings $onboardings)
    {
        $this->allowed($onboardings);
        $me = auth()->user();
        $manage = $onboardings->canManage($me);
        $preview = null;
        if ($manage && $this->starting && ($starter = User::find((int) $this->userId))) {
            $templates = $onboardings->templatesFor($starter);
            $preview = ['names' => $templates->map->label()->implode(', '), 'count' => $templates->sum(fn ($t) => $t->steps->count())];
        }

        return view('livewire.onboarding.index', [
            'manage' => $manage, 'waiting' => $onboardings->waiting($me), 'lists' => $onboardings->visibleTo($me), 'svc' => $onboardings, 'me' => $me,
            'people' => $manage && $this->starting ? User::whereNull('anonymised_at')->orderBy('name')->limit(500)->get(['id', 'name', 'is_active']) : collect(),
            'managers' => $manage && $this->starting ? User::where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name']) : collect(),
            'preview' => $preview, 'today' => Zone::now()->format('Y-m-d'),
        ])->title(__('onboarding.title'));
    }
}
