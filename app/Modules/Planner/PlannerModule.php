<?php

namespace App\Modules\Planner;

use App\Livewire\Planner\TodayWidget;
use App\Models\Reminder;
use App\Models\Todo;
use App\Modules\Module;
use App\Modules\NavItem;
use Illuminate\Console\Application as Artisan;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Livewire;

/** Personal planner: to-dos and reminders. Private to each person; reminders arrive in the notification bell (and by email if asked). */
class PlannerModule implements Module
{
    public function key(): string
    {
        return 'planner';
    }

    public function permissions(): array
    {
        return ['planner' => ['planner.use']];
    }

    public function defaultGrants(): array
    {
        return ['employee' => ['planner.use'], 'manager' => ['planner.use'], 'auditor' => ['planner.use']];
    }

    public function packSections(): array
    {
        return [];
    }

    public function homeRoute(): ?string
    {
        return 'planner.todos';
    }

    public function homeWidgets(): array
    {
        return ['planner-today'];
    }

    public function tile(): ?array
    {
        return ['name' => 'planner.title', 'description' => 'planner.tile', 'icon' => 'bx-check-square', 'visibility' => 'permission', 'permission' => 'planner.use'];
    }

    public function navigation(): array
    {
        return [new NavItem('planner.todos', 'planner.title', 'bx-check-square', ['planner.*'], anyOf: ['planner.use'], requireSignIn: true, order: 30, group: 'workspace')];
    }

    public function boot(): void
    {
        Relation::morphMap(['todo' => Todo::class, 'reminder' => Reminder::class]);
        Livewire::component('planner-today', TodayWidget::class);
        Artisan::starting(fn (Artisan $artisan) => $artisan->resolve(DispatchRemindersCommand::class));
    }
}
