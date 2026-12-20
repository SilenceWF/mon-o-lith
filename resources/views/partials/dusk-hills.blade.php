{{-- The Pastel style's illustrated header: sky, sun or moon, drifting clouds, a balloon, hills with pines, a little house and a
     meadow of flowers. Every colour is a variable (see the "Pastel header" section of resources/css/styles.css), so the same
     picture is morning, afternoon, evening or night, in the light and the dark theme. Pure decoration: hidden from assistive tech. --}}
@php
    // [x, height, colour, size] for each flower in the meadow
    $flowers = [[88, 96, 'pink', 30], [150, 62, 'lilac', 24], [236, 128, 'peach', 34], [318, 74, 'white', 24], [412, 104, 'pink', 30], [506, 58, 'lilac', 22], [634, 118, 'peach', 32], [716, 70, 'pink', 24], [812, 132, 'lilac', 34], [896, 64, 'white', 22], [992, 108, 'peach', 30], [1070, 76, 'pink', 24], [1146, 120, 'lilac', 32]];
    $sprouts = [44, 196, 276, 372, 462, 560, 676, 760, 850, 944, 1030, 1112, 1178];
    $pinesFar = [[34, 346, .9], [66, 336, 1.1], [104, 326, .8], [1056, 312, .9], [1092, 304, 1.15], [1134, 312, .85], [1170, 326, 1]];
    $pinesMid = [[22, 392, 1.1], [58, 386, .9], [470, 408, 1], [504, 412, .8], [828, 386, 1.1], [866, 380, .95], [904, 384, 1.2], [1170, 372, 1.1]];
    $stars = [[90, 40, 1.6], [180, 90, 1.2], [260, 30, 1.8], [380, 74, 1.2], [520, 28, 1.6], [610, 96, 1.2], [700, 46, 1.8], [790, 20, 1.2], [860, 82, 1.6], [960, 36, 1.2], [1040, 90, 1.8], [1120, 30, 1.4], [440, 130, 1.2], [1000, 140, 1.2]];
@endphp
<svg class="dusk" viewBox="0 0 1200 460" preserveAspectRatio="xMidYMax slice" focusable="false" aria-hidden="true">
    <defs>
        <linearGradient id="dk-sky" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" style="stop-color: var(--sky-top)"/><stop offset=".55" style="stop-color: var(--sky-mid)"/><stop offset="1" style="stop-color: var(--sky-low)"/>
        </linearGradient>
        <radialGradient id="dk-glow"><stop offset="0" style="stop-color: var(--glow); stop-opacity: .85"/><stop offset=".45" style="stop-color: var(--glow); stop-opacity: .25"/><stop offset="1" style="stop-color: var(--glow); stop-opacity: 0"/></radialGradient>
        <linearGradient id="dk-ray" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color: var(--sun); stop-opacity: 0"/><stop offset="1" style="stop-color: var(--sun); stop-opacity: .5"/></linearGradient>
        <linearGradient id="dk-mist" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color: var(--glow); stop-opacity: 0"/><stop offset="1" style="stop-color: var(--glow); stop-opacity: .38"/></linearGradient>
        <clipPath id="dk-envelope"><path d="M0 -34 C30 -34 36 -4 22 14 C18 20 10 26 6 30 H-6 C-10 26 -18 20 -22 14 C-36 -4 -30 -34 0 -34Z"/></clipPath>
        <symbol id="dk-bloom" viewBox="-20 -20 40 40">
            <g fill="currentColor"><ellipse cx="0" cy="-10" rx="7" ry="10"/><ellipse cx="0" cy="-10" rx="7" ry="10" transform="rotate(72)"/><ellipse cx="0" cy="-10" rx="7" ry="10" transform="rotate(144)"/><ellipse cx="0" cy="-10" rx="7" ry="10" transform="rotate(216)"/><ellipse cx="0" cy="-10" rx="7" ry="10" transform="rotate(288)"/></g>
            <circle r="5.5" style="fill: var(--f-core)"/>
        </symbol>
        <symbol id="dk-pine" viewBox="-14 -44 28 46"><path d="M0 -42 L9 -22 H4 L12 -6 H3 V2 H-3 V-6 H-12 L-4 -22 H-9Z"/></symbol>
        <symbol id="dk-cloud" viewBox="0 0 140 56"><path d="M18 52 C4 52 0 36 14 32 C14 18 32 10 46 20 C52 4 82 4 90 24 C108 14 128 26 120 42 C118 50 112 52 106 52Z"/></symbol>
    </defs>

    <rect width="1200" height="460" fill="url(#dk-sky)"/>

    <g class="dk-stars" style="opacity: var(--star-o)">
        @foreach ($stars as $i => [$x, $y, $r])<circle cx="{{ $x }}" cy="{{ $y }}" r="{{ $r }}" style="fill: var(--star); animation-delay: -{{ $i * 0.7 }}s"/>@endforeach
    </g>

    <g class="dk-sun" style="transform: translate(var(--sun-x), var(--sun-y)); opacity: var(--sun-o)">
        <circle r="260" fill="url(#dk-glow)"/>
        <g class="dk-rays">@for ($i = 0; $i < 16; $i++)<path d="M-7 -70 L0 -520 L7 -70Z" fill="url(#dk-ray)" transform="rotate({{ $i * 22.5 }})"/>@endfor</g>
        <circle r="46" style="fill: var(--sun)"/>
    </g>
    <g class="dk-moon" style="transform: translate(var(--moon-x), var(--moon-y)); opacity: var(--moon-o)">
        <circle r="150" fill="url(#dk-glow)"/>
        <path d="M0 -34 A34 34 0 1 0 22 26 A27 27 0 1 1 0 -34Z" style="fill: var(--moon)"/>
    </g>

    <g class="dk-clouds" style="fill: var(--cloud)">
        <use class="dk-cloud c1" href="#dk-cloud" x="340" y="246" width="150" height="60"/>
        <use class="dk-cloud c2" href="#dk-cloud" x="610" y="214" width="200" height="80" style="opacity: .8"/>
        <use class="dk-cloud c3" href="#dk-cloud" x="980" y="270" width="120" height="48" style="opacity: .9"/>
    </g>

    <g class="dk-birds" fill="none" stroke-width="2" stroke-linecap="round" style="stroke: var(--bird); opacity: var(--bird-o)">
        <path class="b1" d="M690 262 q6 -8 12 0 q6 -8 12 0"/><path class="b2" d="M730 246 q5 -6 10 0 q5 -6 10 0"/><path class="b3" d="M652 240 q4 -5 8 0 q4 -5 8 0"/>
    </g>

    <g class="dk-balloon" transform="translate(520 226)">
        <g class="float">
            <g clip-path="url(#dk-envelope)"><rect x="-40" y="-40" width="80" height="80" fill="#ff9ec4"/><rect x="-14" y="-40" width="28" height="80" fill="#fff0d9"/><rect x="-40" y="-40" width="26" height="80" fill="#ffb98a"/><rect x="14" y="-40" width="26" height="80" fill="#b9a2ff"/></g>
            <path d="M-6 30 L-7 46 M6 30 L7 46" stroke="#6a4a5a" stroke-width="1.2"/><rect x="-8" y="46" width="16" height="10" rx="2" fill="#a56a52"/>
        </g>
    </g>

    <path d="M0 340 C120 300 220 290 340 320 S560 352 700 318 S960 270 1200 322 V460 H0Z" style="fill: var(--hill-far)"/>
    <g style="fill: var(--tree-far)">@foreach ($pinesFar as [$x, $y, $s])<use href="#dk-pine" x="{{ $x - 14 * $s }}" y="{{ $y - 44 * $s }}" width="{{ 28 * $s }}" height="{{ 46 * $s }}"/>@endforeach</g>
    <rect x="0" y="300" width="1200" height="160" fill="url(#dk-mist)"/>

    <path d="M0 386 C140 350 260 346 400 376 S700 408 860 374 S1080 346 1200 380 V460 H0Z" style="fill: var(--hill-mid)"/>
    <g style="fill: var(--tree)">@foreach ($pinesMid as [$x, $y, $s])<use href="#dk-pine" x="{{ $x - 14 * $s }}" y="{{ $y - 44 * $s }}" width="{{ 28 * $s }}" height="{{ 46 * $s }}"/>@endforeach</g>

    <g class="dk-house" transform="translate(1004 372)">
        <rect x="-20" y="-26" width="40" height="26" rx="2" style="fill: var(--house)"/><path d="M-27 -25 L0 -49 L27 -25Z" style="fill: var(--roof)"/><rect x="11" y="-47" width="9" height="15" style="fill: var(--roof)"/>
        <rect x="-6" y="-19" width="12" height="12" rx="1.5" style="fill: var(--window)"/><rect x="-6" y="-19" width="12" height="12" rx="1.5" style="fill: var(--window); filter: blur(5px); opacity: .7"/>
        <g class="smoke"><circle cx="15" cy="-54" r="4"/><circle cx="19" cy="-64" r="5.5"/></g>
    </g>

    <path d="M0 428 C200 406 380 420 560 432 S900 410 1200 430 V460 H0Z" style="fill: var(--hill-near)"/>

    @foreach ($flowers as $i => [$x, $h, $color, $size])
        <g class="dk-flower" style="--d: -{{ $i * 0.55 }}s">
            <path d="M{{ $x }} 452 C{{ $x - 6 }} {{ 452 - $h * .45 }} {{ $x + 7 }} {{ 452 - $h * .75 }} {{ $x }} {{ 452 - $h }}" fill="none" stroke-width="3" stroke-linecap="round" style="stroke: var(--stem)"/>
            <path d="M{{ $x }} {{ 452 - $h * .3 }} q-16 -6 -20 -20 q16 0 20 20Z M{{ $x }} {{ 452 - $h * .5 }} q16 -4 22 -18 q-18 -2 -22 18Z" style="fill: var(--leaf)"/>
            <use href="#dk-bloom" x="{{ $x - $size }}" y="{{ 452 - $h - $size }}" width="{{ $size * 2 }}" height="{{ $size * 2 }}" style="color: var(--f-{{ $color }})"/>
        </g>
    @endforeach
    <g style="fill: var(--leaf)">@foreach ($sprouts as $x)<path transform="translate({{ $x }} 456) scale(.7)" d="M0 0 C-10 -8 -16 -18 -12 -26 C-4 -20 0 -10 0 0Z M0 0 C10 -10 16 -16 14 -28 C6 -22 0 -12 0 0Z"/>@endforeach</g>
</svg>
