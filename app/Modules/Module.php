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

    /** Called when the application boots (register routes' view namespaces, listeners…). */
    public function boot(): void;
}
