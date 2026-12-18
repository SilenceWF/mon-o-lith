{{-- The appearance panel: a glass slide-over (a bottom sheet on phones). The Livewire component is loaded the first
     time the panel is shown (lazy) and kept while navigating (@persist), so changes never reload the page. --}}
@persist('appearance')
    <div x-data="{ open: false }" x-cloak @hub:appearance.window="open = true" @keydown.escape.window="open = false"
        x-show="open" class="fixed inset-0 z-[65] flex items-end justify-end sm:items-stretch sm:p-3" role="dialog" aria-modal="true" aria-label="{{ __('appearance.title') }}">
        <div class="absolute inset-0 bg-black/25 sm:bg-transparent" @click="open = false" x-show="open" x-transition.opacity></div>
        <div class="glass-strong relative flex max-h-[88dvh] w-full flex-col overflow-hidden !rounded-t-3xl sm:max-h-none sm:w-[26rem] sm:!rounded-3xl"
            x-show="open" x-trap.noscroll="open" x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-8 opacity-0 sm:translate-x-8 sm:translate-y-0"
            x-transition:enter-end="translate-y-0 opacity-100 sm:translate-x-0" x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="translate-y-8 opacity-0 sm:translate-x-8 sm:translate-y-0">
            <button type="button" class="icon-btn absolute end-3 top-3 z-10" @click="open = false" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
            <livewire:appearance lazy />
        </div>
    </div>
@endpersist
