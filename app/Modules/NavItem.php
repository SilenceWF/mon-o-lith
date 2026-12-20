<?php

namespace App\Modules;

use App\Models\User;

/** One entry of the dock / tab bar. */
class NavItem
{
    /**
     * @param  string  $route  route name
     * @param  string  $label  translation key
     * @param  string  $icon  Boxicons name, e.g. bx-calendar (see boxicons.com)
     * @param  string[]  $active  route-name patterns that mark the entry as current (e.g. ['rooms.*'])
     * @param  string[]|null  $anyOf  shown to people who hold at least one of these permissions (null: to everyone,
     *                                visitors included)
     * @param  bool  $requireSignIn  hide from visitors
     * @param  bool  $anywhere  count permissions held for a single department too (default: company-wide only)
     * @param  string  $group  where it sits in the rail: top (home), workspace, company, or bottom (the settings gear); other names make a group of their own
     */
    public function __construct(
        public string $route,
        public string $label,
        public string $icon,
        public array $active = [],
        public ?array $anyOf = null,
        public bool $requireSignIn = false,
        public int $order = 50,
        public bool $anywhere = false,
        public string $group = 'workspace',
    ) {}

    public function visibleTo(?User $user): bool
    {
        if ($user === null) {
            return $this->anyOf === null && ! $this->requireSignIn;
        }
        if ($this->anyOf === null) {
            return true;
        }
        foreach ($this->anyOf as $permission) {
            if ($this->anywhere ? $user->hasPermissionAnywhere($permission) : $user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    public function isCurrent(): bool
    {
        return request()->routeIs($this->active ?: [$this->route]);
    }
}
