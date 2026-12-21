<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font: 14px/1.3 -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #111; background: #eee; }
        .bar { display: flex; gap: 8px; align-items: center; padding: 12px 16px; background: #fff; border-bottom: 1px solid #ccc; }
        .bar button, .bar a { font: inherit; padding: 8px 14px; border: 1px solid #111; border-radius: 8px; background: #fff; color: #111; text-decoration: none; cursor: pointer; }
        .bar h1 { font-size: 16px; margin: 0 auto 0 8px; }
        .sheet { display: flex; flex-wrap: wrap; gap: 6mm; padding: 16px; justify-content: center; }
        .badge { position: relative; width: 90mm; height: 60mm; overflow: hidden; background: #fff; border: 0.3mm solid #111; border-radius: 3mm; display: flex; flex-direction: column; break-inside: avoid; }
        .badge .top { display: flex; justify-content: space-between; align-items: center; padding: 2.2mm 4mm; background: {{ $brand['header'] }}; color: #fff; font-weight: 800; letter-spacing: .08em; font-size: 4.2mm; }
        .badge .top small { font-weight: 600; letter-spacing: 0; font-size: 3mm; opacity: .9; max-width: 50%; text-align: end; }
        .badge .body { display: flex; flex: 1; gap: 3mm; padding: 3mm 4mm; min-height: 0; }
        .badge .who { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .badge .name { font-size: 6.4mm; font-weight: 800; line-height: 1.05; overflow-wrap: anywhere; }
        .badge .company { font-size: 3.8mm; color: #333; margin-top: 1mm; }
        .badge .meta { margin-top: auto; font-size: 3.2mm; color: #222; }
        .badge .meta strong { font-weight: 700; }
        .badge .qrbox { width: 26mm; flex: none; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .badge .qrbox .qr { width: 26mm; height: 26mm; display: block; }
        .badge .code { font: 700 3.6mm ui-monospace, Menlo, Consolas, monospace; letter-spacing: .12em; margin-top: 1mm; }
        .badge .number { position: absolute; top: 10.5mm; right: 4mm; font-weight: 800; font-size: 4mm; border: 0.4mm solid #111; border-radius: 1.5mm; padding: 0 2mm; }
        .badge .foot { padding: 0 4mm 2.4mm; font-size: 2.6mm; color: #444; }
        .none { padding: 40px; text-align: center; }
        @media print {
            body { background: #fff; } .bar, .none-screen { display: none; } .sheet { padding: 0; gap: 0; justify-content: flex-start; }
            @if ($sheet) @page { size: A4; margin: 8mm; } .badge { margin: 0 4mm 4mm 0; }
            @else @page { size: 90mm 60mm; margin: 0; } .badge { border: 0; border-radius: 0; page-break-after: always; margin: 0; }
            @endif
        }
    </style>
</head>
<body>
<header class="bar"><h1>{{ $title }}</h1><button type="button" onclick="window.print()">{{ __('visitors.badges.print') }}</button><a href="{{ url()->previous() }}" onclick="if (history.length > 1) { history.back(); return false; }">{{ __('ui.close') }}</a></header>
<main>
@if ($badges === [])
    <p class="none">{{ __('visitors.badges.none') }}</p>
@else
    <div class="sheet">
        @foreach ($badges as $b)
            <article class="badge">
                <div class="top"><span>{{ __('visitors.badges.visitor') }}</span><small>{{ $brand['company'] }}</small></div>
                @if ($b['number'])<span class="number">{{ $b['number'] }}</span>@endif
                <div class="body">
                    <div class="who">
                        <div class="name">{{ $b['name'] }}</div>
                        @if ($b['company'])<div class="company">{{ $b['company'] }}</div>@endif
                        <div class="meta">
                            @if ($b['host'])<div><strong>{{ __('visitors.badges.visiting', ['host' => $b['host']]) }}</strong></div>@endif
                            <div>{{ $b['valid'] }}</div>
                        </div>
                    </div>
                    <div class="qrbox">@if ($b['qr']){!! $b['qr'] !!}@endif<div class="code" translate="no">{{ $b['code'] }}</div></div>
                </div>
                <div class="foot">{{ __('visitors.badges.leave') }}</div>
            </article>
        @endforeach
    </div>
@endif
</main>
</body>
</html>
