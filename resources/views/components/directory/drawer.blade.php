@props(['title', 'close' => 'close'])
{{-- A glass panel that slides in from the side. Closes with Escape, a click outside or the X; focus stays inside. --}}
<div x-data="{ show: false }" x-init="$nextTick(() => show = true)" @keydown.escape.window="$wire.{{ $close }}()" class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="{{ $title }}">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" x-show="show" x-transition.opacity.duration.200ms wire:click="{{ $close }}"></div>
    <aside x-show="show" x-trap.noscroll="show" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-x-8 opacity-0" x-transition:enter-end="translate-x-0 opacity-100"
        class="glass-strong absolute inset-y-3 end-3 flex w-[min(44rem,calc(100vw-1.5rem))] flex-col !rounded-3xl">
        <header class="flex items-center justify-between gap-3 border-b border-line/70 px-5 py-4 sm:px-6">
            <h2 class="text-xl">{{ $title }}</h2>
            <button type="button" class="icon-btn" wire:click="{{ $close }}" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
        </header>
        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6">{{ $slot }}</div>
        @isset($footer)
            <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-line/70 px-5 py-4 sm:px-6">{{ $footer }}</footer>
        @endisset
    </aside>
</div>
