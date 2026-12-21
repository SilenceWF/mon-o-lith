<?php

namespace App\Modules\Onboarding;

use App\Livewire\Onboarding\TodayWidget;
use App\Models\Onboarding;
use App\Models\OnboardingTemplate;
use App\Modules\Module;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Livewire;

/** New-starter checklists: what each person needs on their first days, per department. See docs/ONBOARDING.md. */
class OnboardingModule implements Module
{
    public function key(): string
    {
        return 'onboarding';
    }

    public function permissions(): array
    {
        return ['onboarding' => ['onboarding.use', 'onboarding.manage']];
    }

    public function defaultGrants(): array
    {
        return ['employee' => ['onboarding.use'], 'manager' => ['onboarding.use'], 'auditor' => ['onboarding.use']];
    }

    public function packSections(): array
    {
        return [new OnboardingPackSection];
    }

    public function homeRoute(): ?string
    {
        return 'onboarding.index';
    }

    public function homeWidgets(): array
    {
        return ['onboarding-today'];
    }

    public function tile(): ?array
    {
        return null; // reached from the home widget and, for the people who run it, the administration
    }

    public function navigation(): array
    {
        return [];
    }

    public function boot(): void
    {
        Relation::morphMap(['onboarding' => Onboarding::class, 'onboarding_template' => OnboardingTemplate::class]);
        Livewire::component('onboarding-today', TodayWidget::class);
    }
}
