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
