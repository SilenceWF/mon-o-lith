<?php

namespace App\Modules\Assets;

use App\Livewire\Assets\NowWidget;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetDeadline;
use App\Models\AssetLoan;
use App\Modules\Module;
use App\Modules\NavItem;
use Illuminate\Console\Application as Artisan;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Livewire;

/** Equipment and vehicles: who has the laptop or the company car, and how many are free. A log of taking and returning, not a booking. */
class AssetsModule implements Module
{
    public function key(): string
    {
        return 'assets';
    }

    public function permissions(): array
    {
        return ['assets' => ['assets.view', 'assets.use', 'assets.record_for_others', 'assets.history', 'assets.manage']];
    }

    public function defaultGrants(): array
    {
        return [
            'employee' => ['assets.view', 'assets.use'],
            'manager' => ['assets.view', 'assets.use', 'assets.record_for_others', 'assets.history'],
            'auditor' => ['assets.view', 'assets.history'],
        ];
    }

    public function packSections(): array
    {
        return [new AssetsPackSection];
    }

    public function homeRoute(): ?string
    {
        return 'assets.index';
    }

    public function homeWidgets(): array
    {
        return ['assets-now'];
    }

    public function tile(): ?array
    {
        return ['name' => 'assets.title', 'description' => 'assets.tile', 'icon' => 'bx-laptop', 'visibility' => 'permission', 'permission' => 'assets.view'];
    }

    public function navigation(): array
    {
        return [new NavItem('assets.index', 'assets.title', 'bx-laptop', ['assets.*'], anyOf: ['assets.view'], requireSignIn: true, order: 50, group: 'company')];
    }

    public function boot(): void
    {
        Relation::morphMap(['asset' => Asset::class, 'asset_category' => AssetCategory::class, 'asset_loan' => AssetLoan::class, 'asset_deadline' => AssetDeadline::class]);
        Livewire::component('assets-now', NowWidget::class);
        Artisan::starting(function (Artisan $artisan) {
            $artisan->resolve(RemindOverdueCommand::class);
            $artisan->resolve(RemindDeadlinesCommand::class);
        });
    }
}
