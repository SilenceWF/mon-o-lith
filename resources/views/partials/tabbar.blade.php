{{-- Phones: a bottom bar with the first four entries and a "More" sheet for the rest (grouped like the rail). --}}
@php
    $tabs = count($nav) > 5 ? array_slice($nav, 0, 4) : $nav;
    $more = count($nav) > 5 ? array_slice($nav, 4) : [];
    $moreCurrent = collect($more)->contains(fn ($i) => $i->isCurrent());
@endphp
<nav class="tabbar" x-data="{ more: false }" style="--tabs: {{ count($tabs) + ($more ? 1 : 0) }}" aria-label="{{ __('ui.nav.main') }}" @keydown.escape.window="more = false">
    @foreach ($tabs as $item)
        <a href="{{ route($item->route) }}" wire:navigate class="tab" @if ($item->isCurrent()) aria-current="page" @endif>{!! icon_svg($item->icon, 'size-6') !!}<span class="max-w-full truncate">{{ __($item->label) }}</span></a>
    @endforeach
    @if ($more)
        <button type="button" class="tab" @click="more = !more" :aria-expanded="more" aria-haspopup="true" @if ($moreCurrent) aria-current="page" @endif>{!! icon_svg('bx-dots-horizontal-rounded', 'size-6') !!}<span>{{ __('ui.nav.more') }}</span></button>
        <div x-show="more" x-cloak x-transition.scale.95.origin.bottom.duration.150ms @click.outside="more = false" class="glass-strong absolute inset-x-0 bottom-full mb-2 space-y-1 !rounded-3xl p-2">
            @foreach ($more as $item)
                <a href="{{ route($item->route) }}" wire:navigate class="dock-link !flex" @click="more = false" @if ($item->isCurrent()) aria-current="page" @endif>
                    <span class="dock-icon">{!! icon_svg($item->icon, 'size-5') !!}</span><span class="dock-label !opacity-100">{{ __($item->label) }}</span>
                </a>
            @endforeach
        </div>
    @endif
</nav>
