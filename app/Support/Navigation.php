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

    /**
     * The same entries for the rail: Home on top, the settings gear at the bottom, and the rest in groups
     * (workspace, company, …). Empty groups do not appear.
     *
     * @return array{top: NavItem[], groups: array<string, NavItem[]>, bottom: NavItem[]}
     */
    public function grouped(?User $user): array
    {
        $out = ['top' => [], 'groups' => [], 'bottom' => []];
        foreach ($this->items($user) as $item) {
            match ($item->group) {
                'top' => $out['top'][] = $item,
                'bottom' => $out['bottom'][] = $item,
                default => $out['groups'][$item->group][] = $item,
            };
        }
        // workspace first, company second, anything a module adds after them
        $rank = fn (string $group) => ($i = array_search($group, ['workspace', 'company'], true)) === false ? 99 : $i;
        uksort($out['groups'], fn ($a, $b) => $rank($a) <=> $rank($b));

        return $out;
    }
}
