<?php

namespace App\Support;

/** The Lucide icons that ship with the app (for the tile icon picker). Read once from the icon package. */
class IconCatalog
{
    /** Common choices for an app tile, shown before anyone searches. */
    private const POPULAR = [
        'layout-grid', 'graduation-cap', 'kanban', 'clipboard-check', 'life-buoy', 'receipt', 'calendar-days', 'door-open',
        'users', 'building-2', 'briefcase', 'file-text', 'wallet', 'truck', 'package', 'wrench', 'shield-check', 'settings',
        'mail', 'phone', 'globe', 'book-open', 'chart-bar', 'newspaper', 'banknote', 'factory', 'warehouse', 'boxes',
        'car', 'plane', 'heart-pulse', 'lightbulb', 'megaphone', 'monitor', 'server', 'database', 'lock-keyhole', 'map-pin',
    ];

    /** @var string[]|null */
    private static ?array $names = null;

    /** @return string[] every icon name, sorted */
    public static function all(): array
    {
        if (self::$names === null) {
            $files = glob(base_path('vendor/mallardduck/blade-lucide-icons/resources/svg/icons/*.svg')) ?: [];
            self::$names = array_map(fn ($f) => basename($f, '.svg'), $files);
            sort(self::$names);
        }

        return self::$names;
    }

    public static function exists(string $name): bool
    {
        return in_array($name, self::all(), true);
    }

    /** @return string[] up to $limit icon names matching the search (or the popular ones when it is empty) */
    public static function search(string $query, int $limit = 60): array
    {
        $query = strtolower(trim($query));
        if ($query === '') {
            return array_values(array_filter(self::POPULAR, fn ($n) => self::exists($n)));
        }

        $starts = $contains = [];
        foreach (self::all() as $name) {
            if (str_starts_with($name, $query)) {
                $starts[] = $name;
            } elseif (str_contains($name, $query)) {
                $contains[] = $name;
            }
        }

        return array_slice(array_merge($starts, $contains), 0, $limit);
    }
}
