<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-dvh">
<div id="hub-root" class="contents">{{-- the glass engine looks for the stage inside this --}}
    @include('partials.stage')
    @php
        $me = auth()->user();
        $nav = app(\App\Support\Navigation::class)->items($me);
        $navGroups = app(\App\Support\Navigation::class)->grouped($me);
        $hubName = setting('company.hub_name') ? loc(setting('company.hub_name')) : null;
    @endphp

    @include('partials.dock', ['groups' => $navGroups])

    <div class="shell">
    <header x-data class="sticky top-0 z-30 mx-auto max-w-[1400px] px-3 pt-[max(0.75rem,env(safe-area-inset-top))] sm:px-6">
        <div class="glass-clear flex items-center gap-2 !rounded-2xl px-3 py-2 sm:gap-3 sm:px-4">
            <a href="{{ route('home') }}" wire:navigate class="flex items-center gap-3">
                @include('partials.logo', ['size' => 'h-8 sm:h-9'])
                @if ($hubName && app(\App\Support\Logo::class)->url())
                    <span class="hidden whitespace-nowrap text-sm font-extrabold tracking-tight text-muted xl:inline">{{ $hubName }}</span>
                @endif
            </a>

            {{-- ⌘K / Ctrl+K --}}
            <button type="button" class="chip ms-auto hidden min-w-0 max-w-80 flex-1 justify-between !rounded-xl !text-muted md:inline-flex" @click="$dispatch('hub:palette')">
                <span class="flex min-w-0 items-center gap-2">{!! icon_svg('bx-search', 'size-4 shrink-0') !!}<span class="truncate">{{ __('ui.palette.placeholder') }}</span></span>
                <kbd class="shrink-0 whitespace-nowrap rounded bg-soft px-1.5 py-0.5 text-xs font-bold" x-data x-text="navigator.platform.includes('Mac') ? '⌘K' : 'Ctrl K'">Ctrl K</kbd>
            </button>

            <div class="ms-auto flex shrink-0 items-center gap-1 md:ms-0">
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

    <div class="mx-auto max-w-[1400px] px-3 sm:px-6">
        <main class="has-tabbar min-w-0 flex-1 py-5 sm:py-6">
            @include('partials.flash')
            @if (config('portal.demo.public'))@include('demo.bar')@elseif ($me && $me->can('settings.manage'))@include('partials.health-banner')@endif
            @if ($me)<livewire:announcements.banner />@endif
            @isset($slot){{ $slot }}@else @yield('content')@endisset

            <footer class="mt-10 hidden text-sm text-ink/70 md:block">
                {{ setting('company.legal_name', setting('company.name')) }}@if (setting('company.frameworks')) · {{ loc(setting('company.frameworks')) }}@endif · <a class="underline" href="{{ route('privacy') }}">{{ __('privacy.notice.eyebrow') }}</a>
            </footer>
        </main>
    </div>
    </div>

    @include('partials.tabbar', ['nav' => $nav, 'groups' => $navGroups])

    @include('partials.signin-sheet')
    @include('partials.palette', ['nav' => $nav])
    @includeIf('partials.appearance-panel')

    <div x-data="toast" x-show="open" x-cloak x-transition.scale.95.origin.bottom.duration.200ms @toast.window="show($event.detail.text ?? $event.detail)" role="status" aria-live="polite"
        class="glass-strong fixed bottom-24 left-1/2 z-50 w-max max-w-[calc(100vw-2rem)] -translate-x-1/2 !rounded-xl px-4 py-3 text-[15px] md:bottom-6" x-text="text"></div>
</div>
    @livewireScriptConfig
</body>
</html>
