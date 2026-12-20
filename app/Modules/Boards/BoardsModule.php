<?php

namespace App\Modules\Boards;

use App\Livewire\Boards\FeedWidget;
use App\Models\Board;
use App\Modules\Module;
use App\Modules\NavItem;
use Illuminate\Console\Application as Artisan;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Livewire;

/** Whiteboards: an infinite canvas for one person, a department or the whole company (the last works like an announcement). */
class BoardsModule implements Module
{
    public function key(): string
    {
        return 'boards';
    }

    public function permissions(): array
    {
        return ['boards' => ['boards.view', 'boards.create', 'boards.publish', 'boards.manage']];
    }

    public function defaultGrants(): array
    {
        return [
            'employee' => ['boards.view', 'boards.create'],
            'manager' => ['boards.view', 'boards.create', 'boards.publish'],
            'auditor' => ['boards.view'],
        ];
    }

    public function packSections(): array
    {
        return [];
    }

    public function homeRoute(): ?string
    {
        return 'boards.index';
    }

    public function homeWidgets(): array
    {
        return ['boards-feed'];
    }

    public function tile(): ?array
    {
        return ['name' => 'boards.title', 'description' => 'boards.tile', 'icon' => 'bx-customize', 'visibility' => 'permission', 'permission' => 'boards.view'];
    }

    public function navigation(): array
    {
        return [new NavItem('boards.index', 'boards.title', 'bx-customize', ['boards.*'], anyOf: ['boards.view'], requireSignIn: true, order: 40, group: 'workspace')];
    }

    public function boot(): void
    {
        Relation::morphMap(['board' => Board::class]);
        Livewire::component('boards-feed', FeedWidget::class);
        Artisan::starting(fn (Artisan $artisan) => $artisan->resolve(PruneBoardsCommand::class));
    }
}
