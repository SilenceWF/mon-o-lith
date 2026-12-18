<?php

namespace App\Support;

/** The icons an app tile can use (for the tile icon picker): every Boxicons icon, outline and solid. */
class IconCatalog
{
    /** Common choices for an app tile, shown before anyone searches. */
    private const POPULAR = [
        'bx-grid-alt', 'bxs-graduation', 'bx-columns', 'bx-task', 'bx-support', 'bx-receipt', 'bx-calendar', 'bx-door-open',
        'bx-group', 'bx-buildings', 'bx-briefcase', 'bx-file', 'bx-wallet', 'bxs-truck', 'bx-package', 'bx-wrench',
        'bx-check-shield', 'bx-cog', 'bx-envelope', 'bx-phone', 'bx-globe', 'bx-book-open', 'bx-bar-chart-alt-2', 'bx-news',
        'bx-money', 'bxs-factory', 'bx-store-alt', 'bx-laptop', 'bx-car', 'bxs-plane-alt', 'bx-pulse', 'bx-bulb', 'bxs-megaphone',
        'bx-desktop', 'bx-server', 'bx-data', 'bx-lock-alt', 'bx-map',
    ];

    /** @return string[] every icon name, sorted */
    public static function all(): array
    {
        return Icons::all();
    }

    public static function exists(string $name): bool
    {
        return in_array($name, Icons::all(), true);
    }

    /** @return string[] up to $limit icon names matching the search (or the popular ones when it is empty) */
    public static function search(string $query, int $limit = 60): array
    {
        $query = strtolower(trim($query));
        if ($query === '') {
            return array_values(array_filter(self::POPULAR, fn ($n) => self::exists($n)));
        }
        $query = preg_replace('/^bxs?-/', '', $query);

        $starts = $contains = [];
        foreach (Icons::all() as $name) {
            $bare = preg_replace('/^bxs?-/', '', $name);
            if (str_starts_with($bare, $query)) {
                $starts[] = $name;
            } elseif (str_contains($bare, $query)) {
                $contains[] = $name;
            }
        }

        return array_slice(array_merge($starts, $contains), 0, $limit);
    }
}
