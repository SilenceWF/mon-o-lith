<?php

namespace App\Auth;

/**
 * The permission catalogue. Modules register their permissions here (see ModuleRegistry); roles only
 * store which of these strings they grant. The wildcard '*' (held by the administrator role) grants all.
 *
 * Names are "area.action". A permission may be checked globally or for one department
 * (see User::hasPermission), e.g. "rooms.approve" for the rooms a department owns.
 */
class Permissions
{
    public const ALL = '*';

    /** Holding the key also grants the listed permissions ("manage" without "view" would make no sense). */
    private const IMPLIES = [
        'users.manage' => ['users.view'],
    ];

    /** @var array<string, string[]> group => permissions */
    private static array $groups = [];

    /** @param string[] $permissions */
    public static function register(string $group, array $permissions): void
    {
        self::$groups[$group] = array_values(array_unique(array_merge(self::$groups[$group] ?? [], $permissions)));
    }

    /** @return array<string, string[]> */
    public static function groups(): array
    {
        return self::$groups;
    }

    /** @return string[] */
    public static function all(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::$groups ?: [[]]))));
    }

    /** The permission plus everything it implies. @return string[] */
    public static function expand(string $permission): array
    {
        return array_merge([$permission], self::IMPLIES[$permission] ?? []);
    }

    public static function exists(string $permission): bool
    {
        return in_array($permission, self::all(), true);
    }

    public static function label(string $permission): string
    {
        $key = 'permissions.'.$permission;
        $text = __($key);

        return $text === $key ? $permission : $text;
    }

    /** Forget everything (tests). */
    public static function flush(): void
    {
        self::$groups = [];
    }
}
