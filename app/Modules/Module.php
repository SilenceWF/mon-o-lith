<?php

namespace App\Modules;

use App\Packs\PackSection;

/**
 * A module plugs into the Hub: it contributes permissions, default role grants, pack sections and
 * (for native modules) a launcher tile that opens one of its pages. See docs/MODULE_GUIDE.md.
 */
interface Module
{
    /** Short id; also the key of its launcher tile. */
    public function key(): string;

    /** @return array<string, string[]> group => permissions */
    public function permissions(): array;

    /**
     * Default grants for the system roles, given once when a permission first appears.
     *
     * @return array<string, string[]> role key => permissions
     */
    public function defaultGrants(): array;

    /** @return PackSection[] extra files a company pack may contain (e.g. rooms.yaml) */
    public function packSections(): array;

    /** Route name of the module's main page, or null for modules without a page. */
    public function homeRoute(): ?string;

    /**
     * Livewire components (by name) shown on the Hub's home page, e.g. "Rooms now". Each decides for itself
     * what a visitor or a signed-in person may see.
     *
     * @return string[]
     */
    public function homeWidgets(): array;

    /**
     * Entries for the dock (desktop) and tab bar (phones).
     *
     * @return NavItem[]
     */
    public function navigation(): array;

    /**
     * The launcher tile that opens this module, offered once to every Hub (an administrator may disable, reorder or
     * delete it afterwards; a company pack may define its own, which wins). Null: the module has no tile.
     *
     * @return array{name: string, description: string, icon: string, visibility: string, permission?: string}|null
     *                                                                                                              translation keys for name and description (written in every language of the Hub)
     */
    public function tile(): ?array;

    /** Called when the application boots (register routes' view namespaces, listeners…). */
    public function boot(): void;
}
