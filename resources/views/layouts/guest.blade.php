<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-dvh">
<div id="hub-root" class="contents">{{-- the glass engine looks for the stage inside this --}}
    @include('partials.stage')
    <div class="mx-auto flex min-h-dvh max-w-6xl flex-col px-4 py-5 pt-[max(1.25rem,env(safe-area-inset-top))] sm:px-6">
        <header class="glass flex items-center justify-between gap-3 !rounded-2xl px-4 py-2.5">
            @include('partials.logo', ['size' => 'h-9'])
            <div class="flex items-center gap-2">@include('partials.theme-toggle')@include('partials.locale')</div>
        </header>
        <main class="flex flex-1 items-center py-10">
            <div class="w-full">@if (config('portal.demo.public') && ! isset($exception) && ! ($bare ?? false))@include('demo.bar')@endif @yield('content')</div>
        </main>
    </div>
</div>
    @livewireScriptConfig
</body>
</html>
