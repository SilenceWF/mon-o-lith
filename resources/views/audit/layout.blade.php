<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · {{ $company }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 14px/1.5 -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #1d1520; background: #fff; }
        main { max-width: 1100px; margin: 0 auto; padding: 28px 24px 60px; }
        h1 { font-size: 26px; margin: 0 0 4px; } h2 { font-size: 17px; margin: 28px 0 8px; border-bottom: 2px solid #1d1520; padding-bottom: 4px; }
        p { margin: 4px 0 8px; } small, .muted { color: #5a5060; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0 12px; font-size: 12.5px; }
        th, td { border: 1px solid #cfc6d0; padding: 5px 8px; text-align: start; vertical-align: top; }
        th { background: #f1ecf2; font-weight: 700; }
        code { font: 11.5px ui-monospace, Menlo, Consolas, monospace; word-break: break-all; }
        .box { border: 2px solid #1d1520; border-radius: 8px; padding: 10px 14px; margin: 14px 0; }
        .ok { border-color: #0f7a3c; background: #eaf7ef; } .bad { border-color: #b3261e; background: #fdecea; }
        .meta { display: grid; grid-template-columns: max-content 1fr; gap: 2px 14px; margin: 8px 0; } .meta dt { font-weight: 700; } .meta dd { margin: 0; }
        .bar { display: flex; gap: 8px; margin-bottom: 18px; } .bar button, .bar a { font: inherit; padding: 8px 14px; border: 1px solid #1d1520; border-radius: 8px; background: #fff; color: #1d1520; text-decoration: none; cursor: pointer; }
        .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 40px; } .sign div { border-top: 1px solid #1d1520; padding-top: 4px; }
        .stale { color: #8a5a00; font-weight: 700; }
        @media print { .bar { display: none; } main { padding: 0; } h2 { break-after: avoid; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
<main>
    <div class="bar"><button type="button" onclick="window.print()">{{ __('evidence.print') }}</button><a href="{{ route('admin.audit') }}">{{ __('evidence.back') }}</a></div>
    @yield('content')
    <p class="muted" style="margin-top:28px"><small>{{ __('evidence.footer', ['hub' => 'mon-o-lith '.$version, 'when' => now()->setTimezone(setting('timezone', config('app.timezone')))->format('Y-m-d H:i'), 'who' => $by->name]) }}</small></p>
</main>
</body>
</html>
