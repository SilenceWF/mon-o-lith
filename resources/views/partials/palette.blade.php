{{-- ⌘K / Ctrl+K: jump to any page or app. The list is built from what this person may see. --}}
@php
    $entries = [];
    foreach ($nav as $item) {
        $entries[] = ['label' => __($item->label), 'hint' => __('ui.palette.page'), 'svg' => icon_svg($item->icon, 'size-5'), 'url' => route($item->route), 'internal' => true];
    }
    foreach (\App\Models\HubApp::enabled()->orderBy('sort_order')->get()->filter(fn ($t) => $t->visibleTo(auth()->user()) && $t->href()) as $tile) {
        $entries[] = ['label' => $tile->label(), 'hint' => $tile->isInternal() ? __('ui.palette.page') : __('ui.palette.app'), 'svg' => icon_svg($tile->icon, 'size-5'), 'url' => $tile->href(), 'internal' => $tile->isInternal() || $tile->open_in === 'self'];
    }
@endphp
@php $quick = auth()->check() ? app(\App\Services\QuickActions\QuickActions::class)->triggers() : null; @endphp
<div x-data="palette(@js($entries), @js($quick))" x-cloak x-show="open" @hub:palette.window="show()" @keydown.window.meta.k.prevent="show()" @keydown.window.ctrl.k.prevent="show()" @keydown.escape.window="open = false"
    class="fixed inset-0 z-[70] flex items-start justify-center p-4 pt-[12vh]" role="dialog" aria-modal="true" aria-label="{{ __('ui.palette.open') }}">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" @click="open = false" x-transition.opacity></div>
    <div class="glass-strong relative w-full max-w-xl overflow-hidden !rounded-3xl" x-show="open" x-transition.scale.origin.top>
        <div class="flex items-center gap-3 border-b border-line/70 px-4">
            {!! icon_svg('bx-search', 'size-5 text-muted') !!}
            <input x-ref="q" x-model="q" type="text" class="h-14 w-full bg-transparent text-lg outline-none placeholder:text-muted" placeholder="{{ __('ui.palette.placeholder') }}"
                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="go()" autocomplete="off" spellcheck="false">
        </div>
        <ul class="max-h-[50vh] overflow-y-auto p-2" role="listbox">
            <template x-for="(item, i) in results" :key="i + item.url">
                <li role="option" :aria-selected="i === active" :aria-disabled="item.action && !item.run ? 'true' : null">
                    <a :href="item.action ? '#' : item.url" @click.prevent="go(item)" @mousemove="active = i"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5" :class="[i === active ? 'bg-brand text-on-brand' : 'hover:bg-soft/70']">
                        <span class="flex size-9 items-center justify-center rounded-lg" :class="i === active ? 'bg-black/10' : 'bg-soft'" x-html="item.svg"></span>
                        <span class="flex-1 truncate font-bold" x-text="item.label"></span>
                        <span class="text-xs font-bold opacity-70" x-text="item.hint"></span>
                    </a>
                </li>
            </template>
            <li x-show="results.length === 0" class="px-3 py-6 text-center text-muted">{{ __('ui.palette.none') }}</li>
        </ul>
        @if ($quick)
            <p class="border-t border-line/70 px-4 py-2 text-xs text-muted">{{ __('ui.quick.hint') }}</p>
        @endif
    </div>
</div>
