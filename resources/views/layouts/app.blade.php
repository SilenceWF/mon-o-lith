<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-dvh">
    @include('partials.stage')
    @php
        $me = auth()->user();
        $nav = app(\App\Support\Navigation::class)->items($me);
        $hubName = setting('company.hub_name') ? loc(setting('company.hub_name')) : null;
    @endphp

    <header x-data class="sticky top-0 z-30 mx-auto max-w-[1400px] px-3 pt-[max(0.75rem,env(safe-area-inset-top))] sm:px-6">
        <div class="glass-strong flex items-center gap-2 !rounded-2xl px-3 py-2 sm:gap-3 sm:px-4" data-lens="bar">
            <a href="{{ route('home') }}" wire:navigate class="flex items-center gap-3">
                @include('partials.logo', ['size' => 'h-8 sm:h-9'])
                @if ($hubName && app(\App\Support\Logo::class)->url())
                    <span class="hidden text-sm font-extrabold tracking-tight text-muted lg:inline">{{ $hubName }}</span>
                @endif
            </a>

            {{-- ⌘K / Ctrl+K --}}
            <button type="button" class="chip ms-auto hidden min-w-56 justify-between !rounded-xl !text-muted md:inline-flex" @click="$dispatch('hub:palette')">
                <span class="flex items-center gap-2">{!! icon_svg('bx-search', 'size-4') !!}{{ __('ui.palette.placeholder') }}</span>
                <kbd class="rounded bg-soft px-1.5 py-0.5 text-xs font-bold" x-data x-text="navigator.platform.includes('Mac') ? '⌘K' : 'Ctrl K'">Ctrl K</kbd>
            </button>

            <div class="ms-auto flex items-center gap-1 md:ms-0">
                <button type="button" class="icon-btn md:hidden" @click="$dispatch('hub:palette')" aria-label="{{ __('ui.palette.open') }}">{!! icon_svg('bx-search', 'size-[18px]') !!}</button>
                @if ($me)<livewire:notifications />@endif
                @includeIf('partials.appearance-button')
                @include('partials.theme-toggle')
                <span class="hidden sm:block">@include('partials.locale')</span>
                @if ($me)
                    @include('partials.user-menu')
                @else
                    <button type="button" class="btn-primary btn-sm ms-1" @click="$dispatch('hub:signin')">{{ __('ui.auth.sign_in') }}</button>
                @endif
            </div>
        </div>
    </header>

    <div class="mx-auto flex max-w-[1400px] gap-5 px-3 sm:px-6">
        {{-- The dock: desktop and tablets. Phones get the tab bar below. --}}
        <aside class="sticky top-24 hidden h-max shrink-0 self-start pt-5 md:block" aria-label="{{ __('ui.nav.main') }}">
            <nav class="glass flex flex-col gap-1 !rounded-3xl p-2">
                @foreach ($nav as $item)
                    <a href="{{ route($item->route) }}" wire:navigate class="dock-link" title="{{ __($item->label) }}" @if ($item->isCurrent()) aria-current="page" @endif>
                        {!! icon_svg($item->icon, 'size-5') !!}<span class="sr-only">{{ __($item->label) }}</span>
                    </a>
                @endforeach
            </nav>
        </aside>

        <main class="has-tabbar min-w-0 flex-1 py-5 sm:py-6">
            @include('partials.flash')
            @isset($slot){{ $slot }}@else @yield('content')@endisset

            <footer class="mt-10 hidden text-sm text-ink/70 md:block">
                {{ setting('company.legal_name', setting('company.name')) }}@if (setting('company.frameworks')) · {{ loc(setting('company.frameworks')) }}@endif
            </footer>
        </main>
    </div>

    <nav class="tabbar" style="--tabs: {{ count($nav) }}" aria-label="{{ __('ui.nav.main') }}">
        @foreach ($nav as $item)
            <a href="{{ route($item->route) }}" wire:navigate class="tab" @if ($item->isCurrent()) aria-current="page" @endif>{!! icon_svg($item->icon, 'size-6') !!}<span class="max-w-full truncate">{{ __($item->label) }}</span></a>
        @endforeach
    </nav>

    @include('partials.signin-sheet')
    @include('partials.palette', ['nav' => $nav])
    @includeIf('partials.appearance-panel')

    <div x-data="toast" x-show="open" x-cloak x-transition.scale.95.origin.bottom.duration.200ms @toast.window="show($event.detail.text ?? $event.detail)" role="status" aria-live="polite"
        class="glass-strong fixed bottom-24 left-1/2 z-50 w-max max-w-[calc(100vw-2rem)] -translate-x-1/2 !rounded-xl px-4 py-3 text-[15px] md:bottom-6" x-text="text"></div>
    @livewireScriptConfig
</body>
</html>
