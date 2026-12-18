{{-- The company pack's colours for each theme (see PackLoader::normaliseColors). --}}
@php
    $map = ['primary' => '--brand', 'primary_dark' => '--brand-dark', 'on_primary' => '--on-brand', 'header' => '--header', 'canvas' => '--canvas', 'surface' => '--surface'];
    $colors = \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []));
    $css = function (array $set) use ($map) {
        $out = '';
        foreach ($set as $k => $v) {
            if (isset($map[$k]) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $v)) {
                $out .= $map[$k].':'.$v.';';
            }
        }
        return $out;
    };
@endphp
@if ($css($colors['light']) || $css($colors['dark']))
<style>
    :root{ {!! $css($colors['light']) !!} }
    :root[data-theme='dark']{ {!! $css($colors['dark']) !!} }
</style>
@endif
{{-- How the glass looks for everyone (pack: branding.glass). Opacity never goes below the floor that keeps text
     readable over any background (App\Support\Backgrounds::MIN_GLASS_OPACITY). Left out when the person asks the
     system for less transparency, so that preference always wins. --}}
@php
    $glass = (array) setting('branding.glass', []);
    $glassLight = '';
    $glassDark = '';
    if (isset($glass['blur']) && is_numeric($glass['blur'])) {
        $blur = '--glass-blur:'.max(0, min(60, (int) $glass['blur'])).'px;';
        $glassLight .= $blur;
        $glassDark .= $blur;
    }
    // A person's own glass blur (Appearance) replaces the company's.
    $own = app(\App\Support\Backgrounds::class)->resolve(auth()->user())['glass'];
    if ($own !== null) {
        $glassLight = preg_replace('/--glass-blur:[^;]*;/', '', $glassLight).'--glass-blur:'.$own.'px;';
        $glassDark = preg_replace('/--glass-blur:[^;]*;/', '', $glassDark).'--glass-blur:'.$own.'px;';
    }
    if (isset($glass['opacity']) && is_numeric($glass['opacity'])) {
        $floor = \App\Support\Backgrounds::MIN_GLASS_OPACITY;
        $glassLight .= '--glass-opacity:'.max($floor, min(95, (int) $glass['opacity'])).'%;';
        $glassDark .= '--glass-opacity:'.max($floor, min(95, (int) $glass['opacity'] - 4)).'%;';
    }
@endphp
@if ($glassLight !== '')
<style>
    @media (prefers-reduced-transparency: no-preference) {
        :root{ {!! $glassLight !!} }
        :root[data-theme='dark']{ {!! $glassDark !!} }
    }
</style>
@endif
