{{-- The rail on the left (tablets and desktops): full height, floating. Home on top, the groups in the middle and the
     settings gear fixed at the bottom. It opens up to show labels when the pointer or the keyboard is on it, and can be
     kept open (remembered in this browser). Phones get the tab bar instead. --}}
<aside class="dock" x-data="dock" aria-label="{{ __('ui.nav.main') }}">
    <nav class="dock-panel glass" aria-label="{{ __('ui.nav.main') }}">
        @foreach ($groups['top'] as $item)
            @include('partials.dock-link', ['item' => $item])
        @endforeach

        <div class="dock-scroll">
            @foreach ($groups['groups'] as $key => $items)
                <div class="dock-group" role="group" aria-labelledby="dg-{{ $key }}">
                    <h2 id="dg-{{ $key }}" class="dock-group-title">{{ \Illuminate\Support\Facades\Lang::has('ui.nav.groups.'.$key) ? __('ui.nav.groups.'.$key) : ucfirst($key) }}</h2>
                    @foreach ($items as $item)
                        @include('partials.dock-link', ['item' => $item])
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="dock-bottom">
            <button type="button" class="dock-link" @click="toggle()" :aria-pressed="pinned" :title="pinned ? @js(__('ui.nav.unpin')) : @js(__('ui.nav.pin'))">
                <span class="dock-icon">{!! icon_svg('bx-chevrons-right', 'size-5 dock-pin-icon') !!}</span>
                <span class="dock-label" x-text="pinned ? @js(__('ui.nav.unpin')) : @js(__('ui.nav.pin'))">{{ __('ui.nav.pin') }}</span>
            </button>
            @foreach ($groups['bottom'] as $item)
                @include('partials.dock-link', ['item' => $item])
            @endforeach
        </div>
    </nav>
</aside>
