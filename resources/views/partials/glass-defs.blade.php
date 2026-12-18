{{-- Lens filters for liquid glass on Chromium (see the Glass section of resources/css/app.css). Each filter bends what is
     behind a pane near its edges, like the bevel of a lens, and leaves the middle alone, so text stays readable.
     The displacement maps are neutral grey (no shift) in the middle; red moves things sideways, green up and down. --}}
@php
    $map = function (string $axis, float $band): string {
        $gradient = $axis === 'x'
            ? "<linearGradient id='g' x1='0' x2='1' y1='0' y2='0'><stop offset='0' stop-color='rgb(255,128,128)'/><stop offset='$band' stop-color='rgb(128,128,128)'/><stop offset='".(1 - $band)."' stop-color='rgb(128,128,128)'/><stop offset='1' stop-color='rgb(0,128,128)'/></linearGradient>"
            : "<linearGradient id='g' x1='0' x2='0' y1='0' y2='1'><stop offset='0' stop-color='rgb(128,255,128)'/><stop offset='$band' stop-color='rgb(128,128,128)'/><stop offset='".(1 - $band)."' stop-color='rgb(128,128,128)'/><stop offset='1' stop-color='rgb(128,0,128)'/></linearGradient>";

        return 'data:image/svg+xml,'.rawurlencode("<svg xmlns='http://www.w3.org/2000/svg' width='100' height='100' viewBox='0 0 100 100' preserveAspectRatio='none'><defs>$gradient</defs><rect width='100' height='100' fill='url(#g)'/></svg>");
    };
    // name => [horizontal band, vertical band, strength in px]
    $lenses = ['lg-lens' => [0.1, 0.1, 22], 'lg-lens-bar' => [0.025, 0.34, 16]];
@endphp
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <defs>
        @foreach ($lenses as $id => [$bx, $by, $scale])
            <filter id="{{ $id }}" x="0" y="0" width="100%" height="100%" color-interpolation-filters="sRGB">
                <feImage href="{{ $map('x', $bx) }}" x="0" y="0" width="100%" height="100%" preserveAspectRatio="none" result="mx"/>
                <feImage href="{{ $map('y', $by) }}" x="0" y="0" width="100%" height="100%" preserveAspectRatio="none" result="my"/>
                {{-- neutral grey + the two edge maps: red from one, green from the other --}}
                <feComposite in="mx" in2="my" operator="arithmetic" k1="0" k2="1" k3="1" k4="-0.5" result="map"/>
                <feDisplacementMap in="SourceGraphic" in2="map" scale="{{ $scale }}" xChannelSelector="R" yChannelSelector="G"/>
            </filter>
        @endforeach
    </defs>
</svg>
