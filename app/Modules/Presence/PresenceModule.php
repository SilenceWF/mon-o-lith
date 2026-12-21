<?php

namespace App\Modules\Presence;

use App\Livewire\Presence\TodayWidget;
use App\Modules\Module;
use Illuminate\Console\Application as Artisan;
use Livewire\Livewire;

/** Voluntary "where I work today": office, remote or away, said by each person themselves. See docs/PRESENCE.md. */
class PresenceModule implements Module
{
    public function key(): string
    {
        return 'presence';
    }

    public function permissions(): array
    {
        return ['presence' => ['presence.use']];
    }

    public function defaultGrants(): array
    {
        return ['employee' => ['presence.use'], 'manager' => ['presence.use'], 'auditor' => ['presence.use']];
    }

    public function packSections(): array
    {
        return [];
    }

    public function homeRoute(): ?string
    {
        return 'presence.index';
    }

    public function homeWidgets(): array
    {
        return ['presence-today'];
    }

    public function tile(): ?array
    {
        return null; // reached from the home widget and the colleagues page
    }

    public function navigation(): array
    {
        return [];
    }

    public function boot(): void
    {
        Livewire::component('presence-today', TodayWidget::class);
        Artisan::starting(fn (Artisan $artisan) => $artisan->resolve(PurgePresenceCommand::class));
    }
}
