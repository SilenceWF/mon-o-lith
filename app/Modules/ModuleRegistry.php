<?php

namespace App\Modules;

use App\Auth\Permissions;
use App\Packs\PackSection;

/** Knows every enabled module (config/portal.php → modules) and feeds the permission catalogue. */
class ModuleRegistry
{
    /** @var array<string, Module> */
    private array $modules = [];

    public function register(Module $module): void
    {
        $this->modules[$module->key()] = $module;
        foreach ($module->permissions() as $group => $permissions) {
            Permissions::register($group, $permissions);
        }
    }

    /** @return array<string, Module> */
    public function all(): array
    {
        return $this->modules;
    }

    public function find(string $key): ?Module
    {
        return $this->modules[$key] ?? null;
    }

    /** @return PackSection[] */
    public function packSections(): array
    {
        $sections = [];
        foreach ($this->modules as $module) {
            array_push($sections, ...$module->packSections());
        }

        return $sections;
    }

    /** @return string[] Livewire component names for the home page, over all modules */
    public function homeWidgets(): array
    {
        $widgets = [];
        foreach ($this->modules as $module) {
            array_push($widgets, ...$module->homeWidgets());
        }

        return $widgets;
    }

    /** @return array<string, string[]> role key => permissions, merged over all modules */
    public function defaultGrants(): array
    {
        $grants = [];
        foreach ($this->modules as $module) {
            foreach ($module->defaultGrants() as $role => $permissions) {
                $grants[$role] = array_values(array_unique(array_merge($grants[$role] ?? [], $permissions)));
            }
        }

        return $grants;
    }
}
