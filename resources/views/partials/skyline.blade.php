{{-- The Cartoon style's illustrated header: an anime city skyline with a sun that sends out speed lines (or a moon and sparkles),
     cel-shaded clouds, a train on a viaduct, lit windows after dark, cherry-blossom petals and a paper plane. Bold ink outlines,
     flat colours, halftone shading. Every colour is a variable (see the "Cartoon header" section of resources/css/styles.css), so
     the same picture is morning, afternoon, evening or night, in the light and the dark theme. Pure decoration: hidden from
     assistive technology. --}}
@php
    // [x, width, height] of the buildings far away (no outline)
    $far = [[0, 70, 130], [66, 50, 96], [112, 64, 150], [172, 46, 110], [214, 76, 170], [286, 54, 120], [336, 60, 90], [392, 48, 140], [436, 70, 104], [504, 58, 160], [558, 52, 112], [614, 68, 92], [678, 50, 150], [724, 72, 118], [794, 56, 168], [848, 48, 100], [892, 74, 136], [962, 54, 112], [1012, 66, 158], [1074, 50, 96], [1120, 80, 140]];
    // [x, width, height, roof] of the middle row: roof is flat, mast, tank or slope
    $mid = [[250, 78, 150, 'mast'], [330, 64, 112, 'flat'], [398, 86, 176, 'tank'], [486, 60, 124, 'slope'], [550, 72, 150, 'flat'], [626, 66, 104, 'mast'], [696, 88, 162, 'slope'], [786, 62, 120, 'flat'], [852, 76, 146, 'tank'], [932, 70, 108, 'flat']];
    // the nearest buildings, framing the picture: [x, width, height, roof]
    $near = [[-20, 110, 250, 'slope'], [96, 74, 196, 'flat'], [176, 92, 150, 'mast'], [1010, 96, 170, 'flat'], [1112, 110, 244, 'slope'], [1060, 70, 210, 'mast']];
    $stars = [[90, 40, 7], [190, 96, 5], [270, 34, 8], [390, 80, 5], [520, 30, 7], [610, 98, 5], [704, 50, 8], [800, 22, 5], [872, 86, 7], [968, 38, 5], [1050, 92, 8], [1120, 34, 6], [450, 140, 5], [1004, 146, 5]];
    $petals = [[120, -20, 0], [320, -30, 3], [520, -10, 6], [760, -40, 2], [940, -20, 5], [1100, -30, 8], [640, -50, 10], [230, -40, 12]];
    $base = 392; // where the middle row stands
@endphp
<svg class="skyline" viewBox="0 0 1200 460" preserveAspectRatio="xMidYMax slice" focusable="false" aria-hidden="true">
    <defs>
        <linearGradient id="sk-sky" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" style="stop-color: var(--sky-top)"/><stop offset=".6" style="stop-color: var(--sky-mid)"/><stop offset="1" style="stop-color: var(--sky-low)"/>
        </linearGradient>
        <radialGradient id="sk-glow"><stop offset="0" style="stop-color: var(--glow); stop-opacity: .9"/><stop offset=".5" style="stop-color: var(--glow); stop-opacity: .28"/><stop offset="1" style="stop-color: var(--glow); stop-opacity: 0"/></radialGradient>
        <linearGradient id="sk-haze" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color: var(--glow); stop-opacity: 0"/><stop offset="1" style="stop-color: var(--glow); stop-opacity: .5"/></linearGradient>
        <pattern id="sk-win" width="14" height="17" patternUnits="userSpaceOnUse"><rect x="3.5" y="4" width="7" height="9" rx="1.2" style="fill: var(--win)"/></pattern>
        <pattern id="sk-dots" width="6" height="6" patternUnits="userSpaceOnUse"><circle cx="3" cy="3" r="1.15" fill="#14103a" opacity=".22"/></pattern>
        <symbol id="sk-cloud" viewBox="0 0 170 74"><path style="fill: var(--cloud-shade)" d="M16 66 C2 66 -2 48 14 44 C14 28 36 20 50 32 C58 12 92 10 100 34 C120 22 146 34 138 54 C136 62 128 66 120 66Z"/><path style="fill: var(--cloud); stroke: var(--ink-line); stroke-width: 3; stroke-linejoin: round" d="M16 62 C2 62 -2 46 14 42 C14 26 36 18 50 30 C58 10 92 8 100 32 C120 20 146 32 138 52 C136 60 128 62 120 62Z"/></symbol>
        <symbol id="sk-spark" viewBox="-10 -10 20 20"><path d="M0 -10 Q1.4 -1.4 10 0 Q1.4 1.4 0 10 Q-1.4 1.4 -10 0 Q-1.4 -1.4 0 -10Z"/></symbol>
        <symbol id="sk-petal" viewBox="-6 -6 12 12"><path d="M0 -6 C6 -4 6 3 0 6 C-1 2 -1 -2 0 -6Z"/></symbol>
    </defs>

    <rect width="1200" height="460" fill="url(#sk-sky)"/>

    <g class="sk-stars" style="opacity: var(--star-o); fill: var(--star)">
        @foreach ($stars as $i => [$x, $y, $r])<use class="sk-star" href="#sk-spark" x="{{ $x - $r }}" y="{{ $y - $r }}" width="{{ $r * 2 }}" height="{{ $r * 2 }}" style="animation-delay: -{{ $i * 0.6 }}s"/>@endforeach
    </g>

    <g class="sk-sun" style="transform: translate(var(--sun-x), var(--sun-y)); opacity: var(--sun-o)">
        <circle r="270" fill="url(#sk-glow)"/>
        <g class="sk-rays" style="fill: var(--sun)">@for ($i = 0; $i < 24; $i++)<path d="M-9 -62 L0 -560 L9 -62Z" opacity="{{ $i % 2 ? .22 : .38 }}" transform="rotate({{ $i * 15 }})"/>@endfor</g>
        <circle r="50" class="ink" style="fill: var(--sun)"/>
        <path d="M-30 -22 A38 38 0 0 1 8 -37" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" opacity=".75"/>
    </g>
    <g class="sk-moon" style="transform: translate(var(--moon-x), var(--moon-y)); opacity: var(--moon-o)">
        <circle r="170" fill="url(#sk-glow)"/>
        <path class="ink" d="M0 -40 A40 40 0 1 0 26 32 A32 32 0 1 1 0 -40Z" style="fill: var(--moon)"/>
        <circle cx="-14" cy="6" r="4" fill="#14103a" opacity=".16"/><circle cx="-6" cy="-14" r="3" fill="#14103a" opacity=".16"/>
    </g>

    <g class="sk-clouds" style="fill: var(--cloud)">
        <use class="sk-cloud c1" href="#sk-cloud" x="300" y="150" width="190" height="83"/>
        <use class="sk-cloud c2" href="#sk-cloud" x="620" y="108" width="250" height="109"/>
        <use class="sk-cloud c3" href="#sk-cloud" x="960" y="170" width="150" height="66"/>
    </g>

    <g class="sk-plane" style="opacity: var(--bird-o)"><g>
        <path d="M-90 8 Q-50 -10 -10 4" fill="none" stroke="#fff" stroke-width="3" stroke-dasharray="2 9" stroke-linecap="round" opacity=".8"/>
        <path class="ink thin" d="M0 0 L38 -9 L22 6 L16 18 L11 6Z" fill="#fff"/><path d="M11 6 L38 -9" stroke="#14103a" stroke-width="1.5" fill="none"/>
    </g></g>

    <g style="fill: var(--bld-far)">@foreach ($far as [$x, $w, $h])<rect x="{{ $x }}" y="{{ $base - 30 - $h }}" width="{{ $w }}" height="{{ $h + 40 }}"/>@endforeach</g>
    <rect x="0" y="250" width="1200" height="170" fill="url(#sk-haze)"/>

    @foreach ($mid as [$x, $w, $h, $roof])
        @php($top = $base - $h)
        <g class="sk-bld">
            @if ($roof === 'mast')<path class="ink thin" d="M{{ $x + $w / 2 }} {{ $top }} V{{ $top - 34 }} M{{ $x + $w / 2 - 8 }} {{ $top - 22 }} H{{ $x + $w / 2 + 8 }}" fill="none"/><circle cx="{{ $x + $w / 2 }}" cy="{{ $top - 36 }}" r="3" fill="#ff5a7a" class="sk-blink"/>@endif
            @if ($roof === 'tank')<g class="ink thin"><rect x="{{ $x + 12 }}" y="{{ $top - 20 }}" width="26" height="20" rx="3" style="fill: var(--bld-mid)"/><path d="M{{ $x + 10 }} {{ $top - 20 }} L{{ $x + 25 }} {{ $top - 32 }} L{{ $x + 40 }} {{ $top - 20 }}Z" style="fill: var(--roof)"/></g>@endif
            @if ($roof === 'slope')<path class="ink" d="M{{ $x }} {{ $top }} L{{ $x + $w * .7 }} {{ $top - 16 }} L{{ $x + $w }} {{ $top }}Z" style="fill: var(--roof)"/>@endif
            <rect class="ink" x="{{ $x }}" y="{{ $top }}" width="{{ $w }}" height="{{ $h + 40 }}" style="fill: var(--bld-mid)"/>
            <rect x="{{ $x + 2 }}" y="{{ $top + 3 }}" width="{{ $w - 4 }}" height="{{ $h - 4 }}" fill="url(#sk-win)" style="opacity: var(--win-o)"/>
            <rect x="{{ $x + $w * .62 }}" y="{{ $top }}" width="{{ $w * .38 }}" height="{{ $h + 40 }}" fill="url(#sk-dots)"/>
        </g>
    @endforeach

    <g class="sk-rail">
        <rect class="ink" x="-10" y="372" width="1220" height="9" style="fill: var(--rail)"/>
        @for ($x = 30; $x < 1200; $x += 96)<rect class="ink thin" x="{{ $x }}" y="381" width="12" height="40" style="fill: var(--rail)"/>@endfor
        <g class="sk-train">
            @foreach ([0, 92, 184] as $i => $dx)
                <g transform="translate({{ $dx }} 0)">
                    <rect class="ink" x="0" y="340" width="88" height="32" rx="7" style="fill: var(--train)"/>
                    <rect x="2" y="357" width="84" height="6" style="fill: var(--sk-accent)"/>
                    @for ($w = 0; $w < 4; $w++)<rect x="{{ 8 + $w * 20 }}" y="345" width="14" height="10" rx="2" style="fill: var(--win-train)"/>@endfor
                    @if ($i === 0)<path class="ink thin" d="M88 348 q12 0 12 12 v12 h-12Z" style="fill: var(--train)"/>@endif
                </g>
            @endforeach
        </g>
    </g>

    @foreach ($near as [$x, $w, $h, $roof])
        @php($top = 440 - $h)
        <g class="sk-bld">
            @if ($roof === 'mast')<path class="ink thin" d="M{{ $x + $w / 2 }} {{ $top }} V{{ $top - 40 }} M{{ $x + $w / 2 - 10 }} {{ $top - 26 }} H{{ $x + $w / 2 + 10 }}" fill="none"/><circle cx="{{ $x + $w / 2 }}" cy="{{ $top - 42 }}" r="3.5" fill="#ff5a7a" class="sk-blink"/>@endif
            @if ($roof === 'slope')<path class="ink" d="M{{ $x }} {{ $top }} L{{ $x + $w * .35 }} {{ $top - 22 }} L{{ $x + $w }} {{ $top }}Z" style="fill: var(--roof)"/>@endif
            <rect class="ink" x="{{ $x }}" y="{{ $top }}" width="{{ $w }}" height="{{ $h + 30 }}" style="fill: var(--bld-near)"/>
            <rect x="{{ $x + 3 }}" y="{{ $top + 4 }}" width="{{ $w - 6 }}" height="{{ $h - 8 }}" fill="url(#sk-win)" style="opacity: var(--win-o)"/>
            <rect x="{{ $x + $w * .6 }}" y="{{ $top }}" width="{{ $w * .4 }}" height="{{ $h + 30 }}" fill="url(#sk-dots)"/>
        </g>
    @endforeach

    <path class="ink" d="M-10 436 C240 428 520 440 760 432 S1100 428 1210 436 V470 H-10Z" style="fill: var(--ground)"/>
    <g class="sk-lamps">
        @foreach ([308, 872] as $x)
            <path class="ink thin" d="M{{ $x }} 438 V398 q0 -10 10 -10 h10" fill="none"/><circle cx="{{ $x + 22 }}" cy="392" r="14" style="fill: var(--lamp); opacity: var(--lamp-o)"/><circle cx="{{ $x + 22 }}" cy="392" r="4.5" class="ink thin" style="fill: var(--lamp)"/>
        @endforeach
    </g>
    <path d="M-10 70 C300 120 600 118 900 80 S1150 70 1210 90" fill="none" stroke-width="2" style="stroke: var(--ink-line)"/>
    <g class="sk-bird" style="opacity: var(--bird-o)"><path class="ink thin" d="M752 100 q9 -12 18 0 q9 -12 18 0" fill="none"/></g>

    <g class="sk-petals" style="fill: var(--petal); opacity: var(--petal-o)">
        @foreach ($petals as $i => [$x, $y, $d])<use class="sk-petal" href="#sk-petal" x="{{ $x }}" y="{{ $y }}" width="16" height="16" style="animation-delay: -{{ $d }}s; animation-duration: {{ 11 + ($i % 4) * 2 }}s"/>@endforeach
    </g>
</svg>
