<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-dvh">
    @include('partials.stage')
    @php($me = auth()->user())
    <header class="mx-auto max-w-[1320px] px-4 pt-[max(1rem,env(safe-area-inset-top))] sm:px-6">
        <div class="glass flex items-center gap-3 !rounded-2xl px-4 py-2.5">
            <a href="{{ route('home') }}" wire:navigate class="flex items-center">@include('partials.logo', ['size' => 'h-9'])</a>
            <div class="ms-auto flex items-center gap-1.5">
                @include('partials.theme-toggle')
                @include('partials.locale')
                @if ($me)
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn-ghost btn-sm" title="{{ $me->name }}">
                            <span class="avatar !size-7 !text-xs">{{ $me->initials() }}</span>
                            <span class="hidden sm:inline">{{ __('ui.nav.logout') }}</span>
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn-primary btn-sm">{{ __('ui.auth.sign_in') }}</a>
                @endif
            </div>
        </div>
    </header>

    <main class="has-tabbar mx-auto max-w-[1320px] px-4 py-6 sm:px-6 sm:py-8">
        @include('partials.flash')
        @isset($slot){{ $slot }}@else @yield('content')@endisset
    </main>

    <div x-data="toast" x-show="open" x-cloak x-transition.opacity @toast.window="show($event.detail)" role="status" aria-live="polite"
        class="glass-strong fixed bottom-24 left-1/2 z-50 w-max max-w-[calc(100vw-2rem)] -translate-x-1/2 !rounded-xl px-4 py-3 text-[15px] md:bottom-6" x-text="text"></div>
    @livewireScriptConfig
</body>
</html>
