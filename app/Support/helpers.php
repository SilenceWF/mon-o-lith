<?php

use App\Support\Settings;
use Illuminate\Support\Carbon;

if (! function_exists('loc')) {
    /**
     * Resolve a translatable value. Accepts a plain string or a map of locale => text
     * (e.g. ['el' => '...', 'en' => '...']) and returns the text for the current locale.
     */
    function loc(mixed $value, ?string $locale = null): string
    {
        if (is_array($value)) {
            if ($value === []) {
                return '';
            }
            $locale ??= app()->getLocale();

            return (string) ($value[$locale]
                ?? $value[setting('default_locale', 'el')]
                ?? reset($value));
        }

        return (string) ($value ?? '');
    }
}

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('ui_locales')) {
    /**
     * Languages offered by the language switch: the pack's own languages first, then every
     * language the interface is translated into (lang/*). Pack texts that are not translated
     * fall back to the pack's default language (see loc()).
     */
    function ui_locales(): array
    {
        static $interface = null;
        $interface ??= array_map('basename', glob(lang_path('*'), GLOB_ONLYDIR) ?: []);

        return array_values(array_unique(array_merge((array) setting('locales', ['el', 'en']), $interface)));
    }
}

if (! function_exists('local_dt')) {
    /** Format a UTC timestamp in the company's timezone. */
    function local_dt(mixed $value, string $format = 'd/m/Y H:i'): string
    {
        if (! $value) {
            return '—';
        }

        return Carbon::parse($value)->timezone(setting('timezone', 'Europe/Athens'))->format($format);
    }
}

if (! function_exists('icon_svg')) {
    /** Render a bundled Lucide icon by name, falling back to a neutral one if unknown. */
    function icon_svg(?string $name, string $class = 'size-6'): string
    {
        foreach ([$name, 'circle-check'] as $candidate) {
            if (! $candidate) {
                continue;
            }
            try {
                return svg('lucide-'.$candidate, $class)->toHtml();
            } catch (Throwable) {
                // try the fallback
            }
        }

        return '';
    }
}

if (! function_exists('upper')) {
    /** Uppercase that follows Greek typography (capitals carry no accent marks). For PDFs, where CSS text-transform gets this wrong. */
    function upper(?string $text): string
    {
        $text = mb_strtoupper((string) $text);

        return strtr($text, ['Ά' => 'Α', 'Έ' => 'Ε', 'Ή' => 'Η', 'Ί' => 'Ι', 'Ό' => 'Ο', 'Ύ' => 'Υ', 'Ώ' => 'Ω', 'ΐ' => 'Ϊ', 'ΰ' => 'Ϋ']);
    }
}

if (! function_exists('today_local')) {
    /** Today's date in the company's timezone. */
    function today_local(): Carbon
    {
        return Carbon::now(setting('timezone', 'Europe/Athens'))->startOfDay();
    }
}

if (! function_exists('long_date')) {
    /** "Thursday 10/12/2026" in the current language, for emails. */
    function long_date(mixed $value): string
    {
        return $value ? Carbon::parse($value)->locale(app()->getLocale())->isoFormat('dddd DD/MM/YYYY') : '—';
    }
}

if (! function_exists('local_date')) {
    function local_date(mixed $value, string $format = 'd/m/Y'): string
    {
        return $value ? Carbon::parse($value)->locale(app()->getLocale())->translatedFormat($format) : '—';
    }
}

if (! function_exists('contrast_color')) {
    /** Black or white, whichever reads better on the given background colour. */
    function contrast_color(?string $hex): string
    {
        $hex = ltrim($hex ?: '#64748B', '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 150 ? '#17121A' : '#FFFFFF';
    }
}

if (! function_exists('live_pushed')) {
    /** True when changes are pushed to open pages (HUB_LIVE=reverb and the broadcaster is set up for it). */
    function live_pushed(): bool
    {
        return config('portal.live.mode') === 'reverb' && config('broadcasting.default') === 'reverb' && filled(config('reverb.apps.apps.0.key'));
    }
}

if (! function_exists('live_poll')) {
    /** Seconds between refreshes of a page others change: the poll interval, or a slow safety net when changes are pushed. */
    function live_poll(int $min = 5): int
    {
        return live_pushed() ? 120 : max($min, (int) config('portal.live.poll_seconds', 20));
    }
}

if (! function_exists('live_client')) {
    /** What the browser needs to listen for pushed changes (public values only), or null when pages poll. */
    function live_client(): ?array
    {
        if (! live_pushed()) {
            return null;
        }

        return array_filter(['key' => config('reverb.apps.apps.0.key')] + (array) config('portal.live.client'), fn ($v) => filled($v));
    }
}
