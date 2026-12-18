<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * The customisable background ("stage") behind the glass.
 *
 * A background is one of:
 *   brand     a mesh of the company's own colours (the default)
 *   gradient  a built-in preset or one the pack defines (branding.backgrounds.gradients)
 *   image     a picture the pack ships (branding.backgrounds.images)
 *   solid     one colour the person picked
 *   upload    the person's own picture (signed-in people only)
 *
 * Signed-in people keep their choice in users.preferences.background, visitors in the session. Nothing
 * chosen (or a choice that no longer exists) falls back to the pack's default, then to "brand".
 *
 * ── How text stays readable on any choice ────────────────────────────────────────────────────────
 * Page headings sit directly on the stage, so the stage itself must keep contrast with the ink colour
 * of each theme (dark ink in the light theme, light ink in the dark theme):
 *   1. Meshes (brand, built-in, pack gradients) are *clamped by construction*: in the light theme every
 *      colour is lightened until its relative luminance is at least LIGHT_MIN_LUM, in the dark theme
 *      darkened until it is at most DARK_MAX_LUM. Any palette a pack author writes is therefore safe.
 *   2. Pictures, solid colours and uploads cannot be clamped, so we measure them (10th / 90th percentile
 *      luminance of a 24x24 sample) and add a "fade" over the stage: white in the light theme, black in
 *      the dark theme, just strong enough to reach the same luminance bounds (see fadeBase()).
 *   3. The person's own "Soften" slider adds more fade on top, never less.
 *   4. Glass panels keep at least MIN_GLASS_OPACITY of their surface colour (partials/brand.blade.php),
 *      so text inside them is readable even over the least favourable spot.
 */
class Backgrounds
{
    public const DEFAULT_KEY = 'brand';

    public const MAX_DIM = 70;

    public const MAX_BLUR = 20;

    /** How blurred a person may make the glass itself (px). The company's own value (branding.glass.blur) may go to 60. */
    public const MAX_GLASS = 48;

    /** The glass blur when neither the pack nor the person says anything (see --glass-blur in app.css). */
    public const DEFAULT_GLASS = 24;

    /** Lowest luminance allowed under dark ink (WCAG: ink ≈ 0.01 → 4.5:1 needs ≈ 0.22; we keep a margin). */
    public const LIGHT_MIN_LUM = 0.26;

    /** Highest luminance allowed under light ink (ink ≈ 0.85 → 4.5:1 needs ≈ 0.15; we keep a margin). */
    public const DARK_MAX_LUM = 0.14;

    /** Glass never keeps less than this share of its surface colour, whatever a pack asks for. */
    public const MIN_GLASS_OPACITY = 55;

    public const UPLOAD_TYPES = ['jpg', 'jpeg', 'png', 'webp'];

    private const HEX = '/^#[0-9a-fA-F]{6}$/';

    /** Where the four colour fields sit: [x %, y %, width %, height %]. Chosen per background by its key. */
    private const LAYOUTS = [
        [[8, 4, 55, 50], [94, 8, 50, 58], [82, 98, 62, 55], [4, 92, 52, 52]],
        [[15, 10, 60, 55], [88, 22, 55, 55], [60, 100, 65, 50], [0, 70, 45, 60]],
        [[0, 0, 70, 60], [100, 30, 55, 60], [70, 100, 60, 55], [20, 95, 50, 50]],
    ];

    /** Names are [el, en]; colours are the four fields of the mesh. */
    public const BUILTIN = [
        'apricot' => ['name' => ['el' => 'Βερίκοκο', 'en' => 'Apricot'], 'colors' => ['#F08A24', '#FFB36B', '#C0322B', '#3A1838']],
        'fig' => ['name' => ['el' => 'Σύκο', 'en' => 'Fig'], 'colors' => ['#7A2E6B', '#D2557F', '#F08A24', '#2C1330']],
        'dusk' => ['name' => ['el' => 'Σούρουπο', 'en' => 'Dusk'], 'colors' => ['#5B4B9A', '#E26D8B', '#F6A55B', '#2B2A5C']],
        'olive' => ['name' => ['el' => 'Ελαιώνας', 'en' => 'Olive grove'], 'colors' => ['#6B7F2A', '#B8C26A', '#2F5D3A', '#E2B04A']],
        'ocean' => ['name' => ['el' => 'Ωκεανός', 'en' => 'Ocean'], 'colors' => ['#0E7490', '#38BDF8', '#0F2A4D', '#2DD4BF']],
        'aurora' => ['name' => ['el' => 'Σέλας', 'en' => 'Aurora'], 'colors' => ['#10B981', '#6366F1', '#EC4899', '#0EA5E9']],
        'midnight' => ['name' => ['el' => 'Μεσάνυχτα', 'en' => 'Midnight'], 'colors' => ['#1E1B4B', '#4338CA', '#0F766E', '#7C3AED']],
        'slate' => ['name' => ['el' => 'Σχιστόλιθος', 'en' => 'Slate'], 'colors' => ['#475569', '#94A3B8', '#1E293B', '#CBD5E1']],
        'paper' => ['name' => ['el' => 'Χαρτί', 'en' => 'Paper'], 'colors' => ['#E7D9C5', '#F5EFE6', '#D6A77A', '#B9C4B3']],
    ];

    /** The CSS custom properties on #stage that this class owns (appearance.js clears them before applying). */
    public const VARS = ['--stage-bg', '--stage-bg-dark', '--stage-img', '--stage-img-dark', '--stage-fade-light', '--stage-fade-dark', '--stage-blur'];

    public function __construct(private Settings $settings) {}

    // ── Storage locations ─────────────────────────────────────────────────────────────────────

    public static function uploadDir(): string
    {
        return (string) config('portal.backgrounds.dir', storage_path('app/private/backgrounds'));
    }

    public static function packDir(): string
    {
        return (string) config('portal.backgrounds.pack_dir', storage_path('app/pack/backgrounds'));
    }

    public static function uploadPath(int $userId): string
    {
        return self::uploadDir().'/'.$userId.'.webp';
    }

    /** The path of a pack image, only for file names on the pack's list. */
    public function packPath(string $file): ?string
    {
        $listed = collect($this->companyImages())->contains(fn ($i) => $i['file'] === $file);
        $path = self::packDir().'/'.basename($file);

        return $listed && is_file($path) ? $path : null;
    }

    // ── What the pack offers ──────────────────────────────────────────────────────────────────

    /** @return array<string, array{name: array, colors: string[]}> */
    public function companyGradients(): array
    {
        $out = [];
        foreach ((array) $this->settings->get('branding.backgrounds.gradients', []) as $g) {
            if (preg_match('/^[a-z0-9_-]+$/', (string) ($g['key'] ?? ''))) {
                $out[$g['key']] = ['name' => (array) ($g['name'] ?? $g['key']), 'colors' => array_values((array) ($g['colors'] ?? []))];
            }
        }

        return $out;
    }

    /** @return array<int, array{key: string, name: array, file: string}> */
    public function companyImages(): array
    {
        $out = [];
        foreach ((array) $this->settings->get('branding.backgrounds.images', []) as $i) {
            if (preg_match('/^[a-z0-9_-]+$/', (string) ($i['key'] ?? '')) && preg_match('/^[a-z0-9_-]+\.(jpe?g|png|webp|svg)$/', (string) ($i['file'] ?? ''))) {
                $out[] = ['key' => $i['key'], 'name' => (array) ($i['name'] ?? $i['key']), 'file' => $i['file']];
            }
        }

        return $out;
    }

    /** The key new people start with: the pack's choice if it exists, else the company-colours mesh. */
    public function companyDefaultKey(): string
    {
        $key = (string) $this->settings->get('branding.backgrounds.default', '');

        return $key !== '' && $this->descriptor($key) !== null ? $key : self::DEFAULT_KEY;
    }

    /** Admin → Settings: change the default for everyone who has not chosen. Returns false for an unknown key. */
    public function setCompanyDefault(string $key): bool
    {
        if ($this->descriptor($key) === null) {
            return false;
        }
        $branding = (array) $this->settings->get('branding', []);
        $branding['backgrounds'] = array_merge((array) ($branding['backgrounds'] ?? []), ['default' => $key]);
        $this->settings->set('branding', $branding);

        return true;
    }

    /**
     * Everything that can be chosen by key (not solid/upload): brand, pack gradients, pack images, built-ins.
     *
     * @return array{type: string, key: string, name: array|string, colors?: string[], file?: string}|null
     */
    public function descriptor(string $key): ?array
    {
        if ($key === self::DEFAULT_KEY) {
            return ['type' => 'brand', 'key' => $key, 'name' => __('appearance.brand')];
        }
        foreach ($this->companyImages() as $image) {
            if ($image['key'] === $key) {
                return ['type' => 'image', 'key' => $key, 'name' => $image['name'], 'file' => $image['file']];
            }
        }
        $company = $this->companyGradients();
        if (isset($company[$key])) {
            return ['type' => 'gradient', 'key' => $key] + $company[$key];
        }
        if (isset(self::BUILTIN[$key])) {
            return ['type' => 'gradient', 'key' => $key] + self::BUILTIN[$key];
        }

        return null;
    }

    // ── The person's choice ───────────────────────────────────────────────────────────────────

    /** The stored choice (possibly stale), or []. */
    public function stored(?User $user): array
    {
        $choice = $user ? $user->pref('background') : session('background');

        return is_array($choice) ? $choice : [];
    }

    private function store(?User $user, array $choice): void
    {
        $user ? $user->setPref('background', $choice ?: null) : session(['background' => $choice]);
    }

    /**
     * Pick a background. $type: brand|gradient|image|solid|upload. Returns false when it is not available to
     * this person (unknown key, bad colour, no upload, an upload as a visitor).
     */
    public function select(?User $user, string $type, ?string $key = null, ?string $color = null): bool
    {
        $keep = array_intersect_key($this->stored($user), array_flip(['dim', 'blur', 'drift', 'glass']));
        $choice = match ($type) {
            'brand' => ['type' => 'brand', 'key' => self::DEFAULT_KEY],
            'gradient', 'image' => $this->selectKey($type, (string) $key),
            'solid' => preg_match(self::HEX, (string) $color) ? ['type' => 'solid', 'color' => strtolower((string) $color)] : null,
            'upload' => $user && is_file(self::uploadPath($user->id)) ? ['type' => 'upload', 'v' => filemtime(self::uploadPath($user->id)), 'stats' => $this->imageStats(self::uploadPath($user->id))] : null,
            default => null,
        };
        if ($choice === null) {
            return false;
        }
        // A new picture does not inherit the old drift (pictures start still, meshes start moving).
        unset($keep['drift']);
        $this->store($user, $choice + $keep);

        return true;
    }

    private function selectKey(string $type, string $key): ?array
    {
        $d = $this->descriptor($key);

        return $d && $d['type'] === $type ? ['type' => $type, 'key' => $key] : null;
    }

    /** The glass blur the company chose (pack: branding.glass.blur), in px. */
    public function companyGlassBlur(): int
    {
        $blur = ((array) setting('branding.glass', []))['blur'] ?? null;

        return is_numeric($blur) ? max(0, min(60, (int) $blur)) : self::DEFAULT_GLASS;
    }

    /** Soften (0-70), background blur (0-20), motion and glass blur (0-48 px). Null leaves a value as it is. */
    public function adjust(?User $user, ?int $dim = null, ?int $blur = null, ?bool $drift = null, ?int $glass = null): void
    {
        $choice = $this->stored($user);
        if ($dim !== null) {
            $choice['dim'] = max(0, min(self::MAX_DIM, $dim));
        }
        if ($blur !== null) {
            $choice['blur'] = max(0, min(self::MAX_BLUR, $blur));
        }
        if ($drift !== null) {
            $choice['drift'] = $drift;
        }
        if ($glass !== null) {
            // The company's own value is not a personal choice: it keeps following the company if that changes.
            $glass = max(0, min(self::MAX_GLASS, $glass));
            $glass === $this->companyGlassBlur() ? $choice = array_diff_key($choice, ['glass' => 1]) : $choice['glass'] = $glass;
        }
        $this->store($user, $choice);
    }

    /** Back to the company default. Removes the person's uploaded picture too. */
    public function reset(?User $user): void
    {
        if ($user) {
            $this->removeUpload($user);
        }
        $this->store($user, []);
    }

    // ── Rendering ─────────────────────────────────────────────────────────────────────────────

    /**
     * What to draw for this person.
     *
     * @return array{type: string, key: ?string, color: ?string, dim: int, blur: int, drift: bool, glass: ?int, glass_effective: int, vars: array<string, string>, style: string, base: array{light: float, dark: float}}
     */
    public function resolve(?User $user): array
    {
        $stored = $this->stored($user);
        $choice = $this->validChoice($stored, $user) ?? $this->defaultChoice();

        $glass = isset($stored['glass']) ? max(0, min(self::MAX_GLASS, (int) $stored['glass'])) : null;

        return $this->render($choice + [
            'dim' => $stored['dim'] ?? 0, 'blur' => $stored['blur'] ?? 0, 'drift' => $stored['drift'] ?? null,
        ]) + ['glass' => $glass, 'glass_effective' => $glass ?? $this->companyGlassBlur()];
    }

    /** A stored choice, if it still points at something that exists. */
    private function validChoice(array $c, ?User $user): ?array
    {
        return match ($c['type'] ?? null) {
            'brand' => ['type' => 'brand', 'key' => self::DEFAULT_KEY],
            'gradient', 'image' => $this->selectKey($c['type'], (string) ($c['key'] ?? '')),
            'solid' => preg_match(self::HEX, (string) ($c['color'] ?? '')) ? ['type' => 'solid', 'color' => strtolower($c['color'])] : null,
            'upload' => $this->validUpload($c, $user),
            default => null,
        };
    }

    private function validUpload(array $c, ?User $user): ?array
    {
        $path = $user ? self::uploadPath($user->id) : null;
        if (! $path || ! is_file($path)) {
            return null;
        }

        return ['type' => 'upload', 'v' => filemtime($path), 'stats' => (array) ($c['stats'] ?? $this->imageStats($path))];
    }

    private function defaultChoice(): array
    {
        $d = $this->descriptor($this->companyDefaultKey());

        return ['type' => $d['type'], 'key' => $d['key']];
    }

    /** Turn a choice (+ dim, blur, drift) into CSS variables for #stage. */
    public function render(array $choice): array
    {
        $dim = max(0, min(self::MAX_DIM, (int) ($choice['dim'] ?? 0)));
        $blur = max(0, min(self::MAX_BLUR, (int) ($choice['blur'] ?? 0)));
        $vars = [];
        $stats = null;
        $type = $choice['type'];
        $key = $choice['key'] ?? null;

        switch ($type) {
            case 'brand':
                [$vars['--stage-bg'], $vars['--stage-img']] = $this->mesh($this->brandColors(false), 'brand', false);
                [$vars['--stage-bg-dark'], $vars['--stage-img-dark']] = $this->mesh($this->brandColors(true), 'brand', true);
                break;
            case 'gradient':
                $colors = $this->descriptor((string) $key)['colors'] ?? [];
                [$vars['--stage-bg'], $vars['--stage-img']] = $this->mesh($colors, (string) $key, false);
                [$vars['--stage-bg-dark'], $vars['--stage-img-dark']] = $this->mesh($colors, (string) $key, true);
                break;
            case 'solid':
                $vars['--stage-bg'] = $vars['--stage-bg-dark'] = $choice['color'];
                $vars['--stage-img'] = $vars['--stage-img-dark'] = 'none';
                $stats = ['lo' => self::luminance($choice['color']), 'hi' => self::luminance($choice['color'])];
                break;
            case 'image':
                $file = $this->descriptor((string) $key)['file'];
                $path = self::packDir().'/'.$file;
                $url = route('bg.pack', ['file' => $file, 'v' => is_file($path) ? filemtime($path) : 0], false);
                $vars['--stage-img'] = $vars['--stage-img-dark'] = 'url("'.$url.'")';
                $vars['--stage-bg'] = '#d9d4d0';
                $vars['--stage-bg-dark'] = '#14101a';
                $stats = is_file($path) ? $this->imageStats($path) : ['lo' => 0.15, 'hi' => 0.7];
                break;
            case 'upload':
                $url = route('bg.me', ['v' => $choice['v'] ?? 0], false);
                $vars['--stage-img'] = $vars['--stage-img-dark'] = 'url("'.$url.'")';
                $vars['--stage-bg'] = '#d9d4d0';
                $vars['--stage-bg-dark'] = '#14101a';
                $stats = ['lo' => (float) ($choice['stats']['lo'] ?? 0.15), 'hi' => (float) ($choice['stats']['hi'] ?? 0.7)];
                break;
        }

        // Meshes are already inside the luminance bounds (base fade 0); everything else is measured.
        $base = $stats ? ['light' => self::fadeBase($stats['lo'], false), 'dark' => self::fadeBase($stats['hi'], true)] : ['light' => 0.0, 'dark' => 0.0];
        $vars['--stage-fade-light'] = (string) self::fade($base['light'], $dim);
        $vars['--stage-fade-dark'] = (string) max(0.12, self::fade($base['dark'], $dim)); // the dark theme always keeps a light veil
        $vars['--stage-blur'] = $blur.'px';

        $drift = $choice['drift'] ?? in_array($type, ['brand', 'gradient'], true);

        return [
            'type' => $type, 'key' => $key, 'color' => $choice['color'] ?? null, 'dim' => $dim, 'blur' => $blur, 'drift' => (bool) $drift,
            'vars' => $vars,
            'style' => collect($vars)->map(fn ($v, $k) => $k.':'.$v)->implode(';'),
            'base' => $base,
        ];
    }

    /** Alpha of the fade at a given softening (0-100): the stronger of the measured need and the person's wish. */
    public static function fade(float $base, int $dim): float
    {
        return round(1 - (1 - $base) * (1 - $dim / 100), 3);
    }

    /**
     * Fade needed so that a picture whose darkest (light theme) or brightest (dark theme) parts have luminance
     * $lum stays within the bounds above. A white (light) or black (dark) layer of alpha a moves $lum to
     * roughly (1-a)·lum + a (light) or (1-a)·lum (dark).
     */
    public static function fadeBase(float $lum, bool $dark): float
    {
        if ($dark) {
            return $lum > self::DARK_MAX_LUM ? round(min(0.85, 1 - self::DARK_MAX_LUM / $lum), 3) : 0.0;
        }

        return $lum < self::LIGHT_MIN_LUM ? round(min(0.75, (self::LIGHT_MIN_LUM - $lum) / (1 - $lum)), 3) : 0.0;
    }

    // ── Meshes ────────────────────────────────────────────────────────────────────────────────

    /** @return string[] the four fields of the company mesh, from the pack's colours of that theme */
    private function brandColors(bool $dark): array
    {
        $theme = $dark ? 'dark' : 'light';
        $defaults = $dark
            ? ['primary' => '#f08a24', 'header' => '#4a2347', 'primary_dark' => '#ffa452']
            : ['primary' => '#f08a24', 'header' => '#3a1838', 'primary_dark' => '#c96a10'];
        $pick = function (string $k) use ($theme, $defaults) {
            $v = $this->settings->get("branding.colors.$theme.$k");

            return preg_match(self::HEX, (string) $v) ? $v : $defaults[$k];
        };
        [$primary, $header, $deep] = [$pick('primary'), $pick('header'), $pick('primary_dark')];

        return [$primary, $header, $deep, self::mix($primary, $header, 0.5)];
    }

    /**
     * A mesh of up to four colour fields as [background-color, background-image], clamped to the luminance bounds
     * of the theme (see the class comment).
     *
     * @param  string[]  $colors
     * @return array{0: string, 1: string}
     */
    private function mesh(array $colors, string $key, bool $dark): array
    {
        $palette = array_values(array_filter($colors, fn ($c) => preg_match(self::HEX, (string) $c)));
        if (count($palette) < 2) {
            $palette = ['#f08a24', '#3a1838'];
        }
        $fields = [];
        for ($i = 0; $i < 4; $i++) {
            $fields[] = $palette[$i % count($palette)];
        }
        if (count($palette) === 2) {
            // Two colours alone would repeat; blend the extra fields so the mesh still has depth.
            $fields[2] = self::mix($palette[0], $palette[1], 0.45);
            $fields[3] = self::mix($palette[1], $palette[0], 0.3);
        }
        $fields = array_map(fn ($c) => $dark ? self::darken($c, self::DARK_MAX_LUM) : self::lighten($c, self::LIGHT_MIN_LUM), $fields);

        $layout = self::LAYOUTS[crc32($key) % count(self::LAYOUTS)];
        $image = [];
        foreach ($fields as $i => $color) {
            [$x, $y, $w, $h] = $layout[$i];
            $image[] = "radial-gradient({$w}% {$h}% at {$x}% {$y}%, {$color}, transparent 66%)";
        }
        $base = $dark ? self::mix($fields[0], '#05030a', 0.55) : self::mix($fields[0], '#ffffff', 0.72);

        return [$base, implode(', ', $image)];
    }

    /**
     * The mesh of a choice for a swatch, both themes: ['light' => [bg, img], 'dark' => [bg, img]].
     *
     * @return array{light: array{0: string, 1: string}, dark: array{0: string, 1: string}}
     */
    private function swatch(array $d): array
    {
        if ($d['type'] === 'brand') {
            return [
                'light' => $this->mesh($this->brandColors(false), 'brand', false),
                'dark' => $this->mesh($this->brandColors(true), 'brand', true),
            ];
        }

        return ['light' => $this->mesh($d['colors'], $d['key'], false), 'dark' => $this->mesh($d['colors'], $d['key'], true)];
    }

    // ── The catalogue shown in the panel ──────────────────────────────────────────────────────

    /**
     * @return array{builtin: array, company: array, mine: array|null} items: id, type, key, label, bg, img, bgDark, imgDark
     */
    public function catalog(?User $user): array
    {
        $company = $this->companyGradients();
        $item = function (array $d, string $label) {
            $s = $this->swatch($d);

            return ['id' => $d['type'].':'.$d['key'], 'type' => $d['type'], 'key' => $d['key'], 'label' => $label,
                'bg' => $s['light'][0], 'img' => $s['light'][1], 'bgDark' => $s['dark'][0], 'imgDark' => $s['dark'][1]];
        };

        $builtin = [$item($this->descriptor(self::DEFAULT_KEY), __('appearance.brand'))];
        foreach (self::BUILTIN as $key => $d) {
            if (! isset($company[$key])) {
                $builtin[] = $item(['type' => 'gradient', 'key' => $key] + $d, loc($d['name']));
            }
        }

        $mine = [];
        foreach ($company as $key => $d) {
            $mine[] = $item(['type' => 'gradient', 'key' => $key] + $d, loc($d['name']));
        }
        foreach ($this->companyImages() as $image) {
            $url = route('bg.pack', ['file' => $image['file'], 'v' => @filemtime(self::packDir().'/'.$image['file']) ?: 0], false);
            $mine[] = ['id' => 'image:'.$image['key'], 'type' => 'image', 'key' => $image['key'], 'label' => loc($image['name']),
                'bg' => '#d9d4d0', 'img' => 'url("'.$url.'")', 'bgDark' => '#14101a', 'imgDark' => 'url("'.$url.'")'];
        }

        $own = null;
        if ($user && is_file(self::uploadPath($user->id))) {
            $url = route('bg.me', ['v' => filemtime(self::uploadPath($user->id))], false);
            $own = ['id' => 'upload:me', 'type' => 'upload', 'key' => 'me', 'label' => __('appearance.my_picture'),
                'bg' => '#d9d4d0', 'img' => 'url("'.$url.'")', 'bgDark' => '#14101a', 'imgDark' => 'url("'.$url.'")'];
        }

        return ['builtin' => $builtin, 'company' => $mine, 'mine' => $own];
    }

    /** The id ("type:key") of what is in use, to mark it in the panel. */
    public function activeId(?User $user): string
    {
        $r = $this->resolve($user);

        return match ($r['type']) {
            'solid' => 'solid',
            'upload' => 'upload:me',
            default => $r['type'].':'.$r['key'],
        };
    }

    // ── Pictures ──────────────────────────────────────────────────────────────────────────────

    /**
     * Store a person's own background: checked by what the bytes really are, decoded and re-encoded as WebP
     * (which drops metadata and anything appended to the file), at most `max_edge` pixels on the long side.
     *
     * @throws InvalidArgumentException with a translated, user-facing message
     */
    public function storeUpload(User $user, UploadedFile $file): void
    {
        $maxKb = (int) config('portal.backgrounds.max_kb', 2048);
        $maxEdge = (int) config('portal.backgrounds.max_edge', 1920);

        $path = $file->getRealPath();
        if (! $path || ! is_file($path)) {
            throw new InvalidArgumentException(__('appearance.errors.invalid'));
        }
        if (filesize($path) > $maxKb * 1024) {
            throw new InvalidArgumentException(__('appearance.errors.too_large', ['mb' => round($maxKb / 1024, 1)]));
        }

        // What it actually is, not what its name or the browser says.
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $info = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? @getimagesize($path) : false;
        if (! $info || $info[0] < 1 || $info[1] < 1) {
            throw new InvalidArgumentException(__('appearance.errors.invalid'));
        }
        // Refuse decompression bombs before decoding anything (a small file can describe a huge picture).
        if ($info[0] * $info[1] > 24_000_000) {
            throw new InvalidArgumentException(__('appearance.errors.dimensions'));
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));
        if (! $source) {
            throw new InvalidArgumentException(__('appearance.errors.invalid'));
        }
        $source = $this->orient($source, $path, $mime);

        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, $maxEdge / max($w, $h));
        $target = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 255, 255, 255, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), $w, $h);

        File::ensureDirectoryExists(self::uploadDir());
        $final = self::uploadPath($user->id);
        $temp = $final.'.tmp';
        $written = imagewebp($target, $temp, 82);
        if (! $written) {
            @unlink($temp);
            throw new InvalidArgumentException(__('appearance.errors.invalid'));
        }
        rename($temp, $final);
    }

    /** Apply the camera's rotation (EXIF) when the exif extension is there; GD itself ignores it. */
    private function orient(\GdImage $image, string $path, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180, 6 => -90, 8 => 90,
            default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }

    public function removeUpload(User $user): void
    {
        File::delete(self::uploadPath($user->id));
    }

    /**
     * Brightness of the darkest and brightest parts of a picture: the 10th and 90th percentile of the relative
     * luminance of a 24x24 sample. SVGs cannot be sampled by GD, so the colours written in the file are used.
     *
     * @return array{lo: float, hi: float}
     */
    public function imageStats(string $path): array
    {
        return Cache::rememberForever('stage-stats:'.md5($path).':'.@filemtime($path), function () use ($path) {
            if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg') {
                return $this->svgStats((string) @file_get_contents($path));
            }
            $image = @imagecreatefromstring((string) @file_get_contents($path));
            if (! $image) {
                return ['lo' => 0.15, 'hi' => 0.7];
            }
            $sample = imagecreatetruecolor(24, 24);
            imagecopyresampled($sample, $image, 0, 0, 0, 0, 24, 24, imagesx($image), imagesy($image));
            $values = [];
            for ($y = 0; $y < 24; $y++) {
                for ($x = 0; $x < 24; $x++) {
                    $rgb = imagecolorat($sample, $x, $y);
                    $values[] = self::luminance(sprintf('#%02x%02x%02x', ($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255));
                }
            }
            sort($values);

            return ['lo' => round($values[(int) (count($values) * 0.1)], 3), 'hi' => round($values[(int) (count($values) * 0.9)], 3)];
        });
    }

    private function svgStats(string $svg): array
    {
        preg_match_all('/#([0-9a-fA-F]{6})\b/', $svg, $m);
        $values = array_map(fn ($h) => self::luminance('#'.$h), $m[1]);

        return count($values) >= 2
            ? ['lo' => round(min($values), 3), 'hi' => round(max($values), 3)]
            : ['lo' => 0.15, 'hi' => 0.7];
    }

    // ── Colour maths ──────────────────────────────────────────────────────────────────────────

    /** @return int[] */
    private static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');

        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }

    /** $t = 0 gives $a, 1 gives $b. */
    public static function mix(string $a, string $b, float $t): string
    {
        [$ra, $rb] = [self::rgb($a), self::rgb($b)];

        return sprintf('#%02x%02x%02x', ...array_map(fn ($i) => (int) round($ra[$i] * (1 - $t) + $rb[$i] * $t), [0, 1, 2]));
    }

    /** WCAG relative luminance, 0 (black) to 1 (white). */
    public static function luminance(string $hex): float
    {
        $lin = fn ($c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        [$r, $g, $b] = self::rgb($hex);

        return 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
    }

    /** Mix with white until the colour is at least $min luminance. */
    public static function lighten(string $hex, float $min): string
    {
        for ($t = 0.0; $t < 1.0 && self::luminance(self::mix($hex, '#ffffff', $t)) < $min; $t += 0.03) {
        }

        return self::mix($hex, '#ffffff', min($t, 1.0));
    }

    /** Mix with a near-black until the colour is at most $max luminance. */
    public static function darken(string $hex, float $max): string
    {
        for ($t = 0.0; $t < 1.0 && self::luminance(self::mix($hex, '#07050b', $t)) > $max; $t += 0.03) {
        }

        return self::mix($hex, '#07050b', min($t, 1.0));
    }
}
