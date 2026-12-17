<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('partials.head', ['title' => __('rooms.display.title')])
    <meta name="robots" content="noindex, nofollow">
</head>
<body class="min-h-dvh overflow-hidden">
    @include('partials.stage')
    <main class="mx-auto flex min-h-dvh max-w-5xl flex-col justify-center p-4 sm:p-8">{{ $slot }}</main>
    @livewireScriptConfig
</body>
</html>
