<?php

namespace App\Modules\Visitors;

use App\Livewire\Visitors\TodayWidget;
use App\Models\Visitor;
use App\Modules\Module;
use App\Modules\NavItem;
use Illuminate\Console\Application as Artisan;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Livewire;

/** Visitors: employees announce who they expect, the front desk checks people in and out and the host is told. */
class VisitorsModule implements Module
{
    public function key(): string
    {
        return 'visitors';
    }

    public function permissions(): array
    {
        return ['visitors' => ['visitors.use', 'visitors.frontdesk']];
    }

    public function defaultGrants(): array
    {
        return ['employee' => ['visitors.use'], 'manager' => ['visitors.use']];
    }

    public function packSections(): array
    {
        return [];
    }

    public function homeRoute(): ?string
    {
        return 'visitors.index';
    }

    public function homeWidgets(): array
    {
        return ['visitors-today'];
    }

    public function tile(): ?array
    {
        return ['name' => 'visitors.title', 'description' => 'visitors.tile', 'icon' => 'bx-id-card', 'visibility' => 'permission', 'permission' => 'visitors.use'];
    }

    public function navigation(): array
    {
        return [new NavItem('visitors.index', 'visitors.title', 'bx-id-card', ['visitors.*'], anyOf: ['visitors.use', 'visitors.frontdesk'], requireSignIn: true, order: 55, group: 'company')];
    }

    public function boot(): void
    {
        Relation::morphMap(['visitor' => Visitor::class]);
        Livewire::component('visitors-today', TodayWidget::class);
        Artisan::starting(fn (Artisan $artisan) => $artisan->resolve(PurgeVisitorsCommand::class));
    }
}
