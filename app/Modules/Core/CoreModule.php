<?php

namespace App\Modules\Core;

use App\Modules\Module;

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

    public function boot(): void {}
}
