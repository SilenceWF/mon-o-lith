<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $brand }}">
    <title>{{ __('ui.offline.title') }}</title>
    <style>
        :root { color-scheme: light dark; --brand: {{ $brand }}; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; padding: 1.5rem; font: 500 17px/1.5 system-ui, -apple-system, 'Segoe UI', sans-serif; background: #faf8f6; color: #1d1520; }
        @media (prefers-color-scheme: dark) { body { background: #141015; color: #f2ece8; } }
        main { max-width: 26rem; text-align: center; }
        .mark { width: 4.5rem; height: 4.5rem; margin: 0 auto 1.25rem; border-radius: 1.2rem; background: var(--brand); display: grid; place-items: center; }
        .mark i { width: 2.2rem; height: 2.2rem; display: grid; grid-template: 1fr 1fr / 1fr 1fr; gap: .2rem; }
        .mark b { background: #fff; border-radius: .3rem; opacity: .95; }
        h1 { margin: 0 0 .5rem; font-size: 1.6rem; }
        p { margin: 0 0 1.5rem; opacity: .8; }
        button { min-height: 2.75rem; padding: 0 1.4rem; border: 0; border-radius: .8rem; background: var(--brand); color: #fff; font: 700 1rem system-ui, sans-serif; cursor: pointer; }
        button:focus-visible { outline: 3px solid var(--brand); outline-offset: 3px; }
    </style>
</head>
<body>
    <main>
        <div class="mark" aria-hidden="true"><i><b></b><b></b><b></b><b></b></i></div>
        <h1>{{ __('ui.offline.title') }}</h1>
        <p>{{ __('ui.offline.text') }}</p>
        <button type="button" onclick="location.reload()">{{ __('ui.offline.retry') }}</button>
    </main>
</body>
</html>
