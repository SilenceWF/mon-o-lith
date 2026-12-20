<?php

namespace App\Modules\Core;

use App\Modules\Module;
use App\Modules\NavItem;

/** The Hub itself: directory, roles, launcher tiles, settings and the audit trail. */
class CoreModule implements Module
{
    public function key(): string
    {
        return 'core';
    }

    public function permissions(): array
    {
        return [
            'hub' => [
                'users.view', 'users.manage', 'roles.manage', 'departments.manage',
                'apps.manage', 'settings.manage', 'audit.view', 'directory.sync',
            ],
        ];
    }

    public function defaultGrants(): array
    {
        return [
            'manager' => ['users.view'],
            'auditor' => ['users.view', 'audit.view'],
        ];
    }

    public function packSections(): array
    {
        return [];
    }

    public function homeRoute(): ?string
    {
        return 'home';
    }

    public function homeWidgets(): array
    {
        return [];
    }

    public function navigation(): array
    {
        return [
            new NavItem('home', 'ui.nav.home', 'bx-home', ['home'], order: 10, group: 'top'),
            // Anyone who can do something in the administration gets the entry; each page checks its own permission.
            new NavItem('admin.home', 'ui.nav.admin', 'bx-cog', ['admin.*'], order: 90, group: 'bottom', anyOf: [
                'users.view', 'users.manage', 'roles.manage', 'departments.manage', 'apps.manage', 'settings.manage', 'audit.view', 'directory.sync',
            ]),
        ];
    }

    public function tile(): ?array
    {
        return null;
    }

    public function boot(): void {}
}
