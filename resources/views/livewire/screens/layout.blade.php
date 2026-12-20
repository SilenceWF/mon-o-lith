<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head', ['title' => __('screens.title')])
    <meta name="robots" content="noindex, nofollow">
    {{-- A wall display scales with the screen: everything is in rem, so the whole picture grows from a laptop to a 4K TV. --}}
    <style>
        html { font-size: clamp(14px, 1.15vw, 40px); }
        body { cursor: none; }
    </style>
</head>
<body class="h-dvh overflow-hidden">
    @include('partials.stage')
    <main class="flex h-dvh flex-col p-[1.5rem]">{{ $slot }}</main>
    @livewireScriptConfig
    <script>
        // A screen runs for weeks: keep it awake, pick up a new version of the Hub now and then, and recover on its own when the
        // network or the server was away (a refused refresh reloads the page after a pause instead of showing an error).
        (() => {
            const keepAwake = () => navigator.wakeLock?.request('screen').catch(() => {});
            keepAwake();
            document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && keepAwake());
            setTimeout(() => location.reload(), 6 * 3600 * 1000);
            window.addEventListener('hub:signin', () => setTimeout(() => location.reload(), 5000));
        })();
    </script>
</body>
</html>
