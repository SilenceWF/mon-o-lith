<?php

namespace App\Support;

/**
 * Icon names. The Hub's icons are Boxicons (resources/svg/boxicons, MIT): "bx-calendar" is the outline and
 * "bxs-calendar" the solid one, exactly as on boxicons.com.
 *
 * Earlier versions used Lucide names ("calendar-days", "graduation-cap"). Packs and saved tiles may still carry them,
 * so those are translated here, and a bare Boxicons name without prefix ("calendar") means the outline icon.
 */
class Icons
{
    /** What shows when a name is unknown. */
    public const FALLBACK = 'bx-check-circle';

    /** The default tile icon. */
    public const DEFAULT_TILE = 'bx-grid-alt';

    /** Lucide name => Boxicons name. */
    private const LEGACY = [
        'arrow-left' => 'bx-left-arrow-alt', 'arrow-right' => 'bx-right-arrow-alt', 'arrow-up-right' => 'bx-link-external',
        'badge' => 'bx-badge', 'badge-check' => 'bxs-badge-check', 'banknote' => 'bx-money', 'blocks' => 'bx-extension',
        'book' => 'bx-book', 'book-open' => 'bx-book-open', 'boxes' => 'bx-package', 'briefcase' => 'bx-briefcase',
        'brush' => 'bx-brush', 'building' => 'bx-building', 'building-2' => 'bx-buildings', 'calendar' => 'bx-calendar',
        'calendar-check' => 'bx-calendar-check', 'calendar-days' => 'bx-calendar', 'calendar-plus' => 'bx-calendar-plus',
        'car' => 'bx-car', 'certificate' => 'bx-certification', 'chart-bar' => 'bx-bar-chart-alt-2', 'check' => 'bx-check',
        'chevron-down' => 'bx-chevron-down', 'chevron-left' => 'bx-chevron-left', 'chevron-right' => 'bx-chevron-right',
        'chevron-up' => 'bx-chevron-up', 'circle-alert' => 'bx-error-circle', 'circle-check' => 'bx-check-circle',
        'clipboard-check' => 'bx-task', 'code' => 'bx-code-alt', 'columns' => 'bx-columns', 'command' => 'bx-command',
        'copy' => 'bx-copy', 'crown' => 'bx-crown', 'database' => 'bx-data', 'door-closed' => 'bx-lock-alt',
        'door-open' => 'bx-door-open', 'download' => 'bx-download', 'eye-off' => 'bx-hide', 'factory' => 'bxs-factory',
        'file-spreadsheet' => 'bx-spreadsheet', 'file-text' => 'bx-file', 'file-up' => 'bx-upload', 'files' => 'bx-copy-alt',
        'flask-conical' => 'bx-vial', 'folder' => 'bx-folder', 'globe' => 'bx-globe', 'graduation-cap' => 'bxs-graduation',
        'grid' => 'bx-grid-alt', 'grip-vertical' => 'bx-dots-vertical-rounded', 'hash' => 'bx-hash',
        'heart-pulse' => 'bx-pulse', 'history' => 'bx-history', 'home' => 'bx-home', 'house' => 'bx-home',
        'hourglass' => 'bx-hourglass', 'image-plus' => 'bx-image-add', 'images' => 'bx-images', 'kanban' => 'bx-columns',
        'key' => 'bx-key', 'languages' => 'bx-world', 'layout' => 'bx-layout', 'layout-dashboard' => 'bx-layout',
        'layout-grid' => 'bx-grid-alt', 'life-buoy' => 'bx-support', 'lightbulb' => 'bx-bulb', 'link' => 'bx-link',
        'link-2-off' => 'bx-unlink', 'list' => 'bx-list-ul', 'loader' => 'bx-loader-alt', 'lock-keyhole' => 'bx-lock-alt',
        'log-out' => 'bx-log-out', 'mail' => 'bx-envelope', 'map' => 'bx-map-alt', 'map-pin' => 'bx-map',
        'megaphone' => 'bxs-megaphone', 'monitor' => 'bx-desktop', 'moon' => 'bx-moon', 'move' => 'bx-move',
        'newspaper' => 'bx-news', 'package' => 'bx-package', 'palette' => 'bx-palette', 'pencil' => 'bx-pencil',
        'phone' => 'bx-phone', 'plane' => 'bxs-plane-alt', 'play' => 'bx-play', 'plus' => 'bx-plus', 'projector' => 'bx-slideshow',
        'receipt' => 'bx-receipt', 'refresh-cw' => 'bx-refresh', 'repeat' => 'bx-repeat', 'rotate-ccw' => 'bx-revision',
        'route' => 'bx-trip', 'save' => 'bx-save', 'scroll-text' => 'bx-notepad', 'search' => 'bx-search', 'send' => 'bx-send',
        'server' => 'bx-server', 'settings' => 'bx-cog', 'settings-2' => 'bx-cog', 'shield-alert' => 'bx-shield-x',
        'shield-check' => 'bx-check-shield', 'shield-question' => 'bx-shield-alt-2', 'ship' => 'bxs-ship',
        'sliders-horizontal' => 'bx-slider-alt', 'store' => 'bx-store', 'sun' => 'bx-sun', 'tablet' => 'bx-tab',
        'tag' => 'bx-purchase-tag', 'target' => 'bx-target-lock', 'trash-2' => 'bx-trash', 'triangle-alert' => 'bx-error',
        'truck' => 'bxs-truck', 'undo-2' => 'bx-undo', 'upload' => 'bx-upload', 'user' => 'bx-user',
        'user-minus' => 'bx-user-minus', 'user-plus' => 'bx-user-plus', 'users' => 'bx-group', 'wallet' => 'bx-wallet',
        'warehouse' => 'bx-store-alt', 'wrench' => 'bx-wrench', 'x' => 'bx-x',
    ];

    /** @var array<string, true>|null */
    private static ?array $known = null;

    /** Every Boxicons name ("bx-calendar", "bxs-calendar"), sorted. @return string[] */
    public static function all(): array
    {
        return array_keys(self::known());
    }

    /** The Boxicons name for what a pack, a saved tile or the code calls an icon, or null when unknown. */
    public static function canonical(?string $name): ?string
    {
        $name = strtolower(trim((string) $name));
        if ($name === '') {
            return null;
        }
        if (isset(self::known()[$name])) {
            return $name;
        }
        $legacy = self::LEGACY[$name] ?? null;
        if ($legacy !== null && isset(self::known()[$legacy])) {
            return $legacy;
        }

        return isset(self::known()['bx-'.$name]) ? 'bx-'.$name : null;
    }

    public static function exists(?string $name): bool
    {
        return self::canonical($name) !== null;
    }

    /** The Lucide names that are translated. @return array<string, string> */
    public static function legacy(): array
    {
        return self::LEGACY;
    }

    /** @return array<string, true> */
    private static function known(): array
    {
        if (self::$known === null) {
            self::$known = [];
            foreach (['bx' => 'regular', 'bxs' => 'solid'] as $prefix => $dir) {
                foreach (glob(resource_path("svg/boxicons/$dir/*.svg")) ?: [] as $file) {
                    self::$known[$prefix.'-'.basename($file, '.svg')] = true;
                }
            }
            ksort(self::$known);
        }

        return self::$known;
    }
}
