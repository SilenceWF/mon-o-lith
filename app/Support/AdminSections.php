<?php

namespace App\Support;

use App\Models\User;

/** The sections of the administration, with the permission each needs (company-wide). */
class AdminSections
{
    /** @return array<string, array{route: string, label: string, icon: string, permission: string}> */
    public static function all(): array
    {
        return [
            'users' => ['route' => 'admin.users', 'label' => 'admin.nav.users', 'icon' => 'bx-group', 'permission' => 'users.view'],
            'departments' => ['route' => 'admin.departments', 'label' => 'admin.nav.departments', 'icon' => 'bx-buildings', 'permission' => 'departments.manage'],
            'roles' => ['route' => 'admin.roles', 'label' => 'admin.nav.roles', 'icon' => 'bx-check-shield', 'permission' => 'roles.manage'],
            'apps' => ['route' => 'admin.apps', 'label' => 'admin.nav.apps', 'icon' => 'bx-grid-alt', 'permission' => 'apps.manage'],
            'entra' => ['route' => 'admin.entra', 'label' => 'admin.nav.entra', 'icon' => 'bx-refresh', 'permission' => 'directory.sync'],
            'announcements' => ['route' => 'admin.announcements', 'label' => 'admin.nav.announcements', 'icon' => 'bxs-megaphone', 'permission' => 'announcements.manage'],
            'onboarding' => ['route' => 'admin.onboarding', 'label' => 'admin.nav.onboarding', 'icon' => 'bx-user-plus', 'permission' => 'onboarding.manage'],
            'privacy' => ['route' => 'admin.privacy', 'label' => 'admin.nav.privacy', 'icon' => 'bx-lock-alt', 'permission' => 'settings.manage'],
            'backups' => ['route' => 'admin.backups', 'label' => 'admin.nav.backups', 'icon' => 'bx-archive', 'permission' => 'settings.manage'],
            'health' => ['route' => 'admin.health', 'label' => 'admin.nav.health', 'icon' => 'bx-pulse', 'permission' => 'settings.manage'],
            'screens' => ['route' => 'admin.screens', 'label' => 'admin.nav.screens', 'icon' => 'bx-tv', 'permission' => 'settings.manage'],
            'settings' => ['route' => 'admin.settings', 'label' => 'admin.nav.settings', 'icon' => 'bx-slider-alt', 'permission' => 'settings.manage'],
            'audit' => ['route' => 'admin.audit', 'label' => 'admin.nav.audit', 'icon' => 'bx-notepad', 'permission' => 'audit.view'],
        ];
    }

    /** @return array<string, array{route: string, label: string, icon: string, permission: string}> the sections this person may open */
    public static function for(?User $user): array
    {
        return array_filter(self::all(), fn (array $s) => $user?->can($s['permission']));
    }
}
