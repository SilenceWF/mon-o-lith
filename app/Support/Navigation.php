<?php

namespace App\Support;

use App\Models\User;
use App\Modules\ModuleRegistry;
use App\Modules\NavItem;

/** What the dock and the tab bar show to this person: every module's entries they may see, in order. */
class Navigation
{
    public function __construct(private ModuleRegistry $modules) {}

    /** @return NavItem[] */
    public function items(?User $user): array
    {
        $items = [];
        foreach ($this->modules->all() as $module) {
            array_push($items, ...$module->navigation());
        }
        $items = array_filter($items, fn (NavItem $i) => $i->visibleTo($user));
        usort($items, fn (NavItem $a, NavItem $b) => $a->order <=> $b->order);

        return array_values($items);
    }
}
