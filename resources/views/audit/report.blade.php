@extends('audit.layout')

@section('content')
    <h1>{{ __('evidence.report.title') }}</h1>
    <p class="muted">{{ $company }}</p>

    <dl class="meta">
        <dt>{{ __('evidence.report.period') }}</dt><dd>{{ ($filters['from'] ?? null) || ($filters['to'] ?? null) ? ($filters['from'] ?? '…').' → '.($filters['to'] ?? '…') : __('evidence.report.all_time') }}</dd>
        @foreach (['q' => 'search', 'area' => 'area'] as $key => $label)
            @if (! empty($filters[$key]))<dt>{{ __('evidence.report.'.$label) }}</dt><dd>{{ $filters[$key] }}</dd>@endif
        @endforeach
        @if ($people)<dt>{{ __('evidence.report.person') }}</dt><dd>{{ $people }}</dd>@endif
        <dt>{{ __('evidence.report.entries') }}</dt><dd>{{ number_format($total) }}@if ($first) · {{ local_dt($first, 'Y-m-d H:i') }} → {{ local_dt($last, 'Y-m-d H:i') }}@endif</dd>
    </dl>

    <div @class(['box', 'ok' => $integrity['ok'], 'bad' => ! $integrity['ok']])>
        <strong>{{ $integrity['ok'] ? __('evidence.report.chain_ok') : __('evidence.report.chain_broken', ['id' => $integrity['broken']]) }}</strong>
        <p>{{ __('evidence.report.chain_text', ['entries' => number_format($integrity['entries']), 'id' => $integrity['last_id']]) }}</p>
        @if ($integrity['last_hash'])<p><small>{{ __('evidence.report.last_hash') }}: <code>{{ $integrity['last_hash'] }}</code></small></p>@endif
    </div>

    <h2>{{ __('evidence.report.summary') }}</h2>
    <table>
        <thead><tr><th>{{ __('evidence.report.area') }}</th><th>{{ __('evidence.report.count') }}</th></tr></thead>
        <tbody>@forelse ($byArea as $r)<tr><td>{{ $r['area'] }}</td><td>{{ number_format($r['n']) }}</td></tr>@empty<tr><td colspan="2">{{ __('evidence.report.none') }}</td></tr>@endforelse</tbody>
    </table>
    @if ($byPerson->isNotEmpty())
        <table>
            <thead><tr><th>{{ __('evidence.report.most_active') }}</th><th>{{ __('evidence.report.count') }}</th></tr></thead>
            <tbody>@foreach ($byPerson as $r)<tr><td>{{ $r['name'] }}</td><td>{{ number_format($r['n']) }}</td></tr>@endforeach</tbody>
        </table>
    @endif

    <h2>{{ __('evidence.report.entries_title') }}</h2>
    @if ($total > $listed)<p class="muted">{{ __('evidence.report.listed_note', ['listed' => number_format($listed), 'total' => number_format($total)]) }}</p>@endif
    <table>
        <thead><tr><th>#</th><th>{{ __('admin.audit.when') }}</th><th>{{ __('admin.audit.action') }}</th><th>{{ __('admin.audit.actor') }}</th><th>{{ __('admin.audit.target') }}</th><th>{{ __('admin.audit.hash') }}</th></tr></thead>
        <tbody>
            @foreach ($logs as $log)
                <tr><td>{{ $log->id }}</td><td>{{ local_dt($log->created_at, 'Y-m-d H:i:s') }}</td><td>{{ $labels($log->action) }}<br><code>{{ $log->action }}</code></td><td>{{ $log->actor?->name }}</td><td>{{ $log->target?->name }}</td><td><code>{{ substr($log->hash, 0, 12) }}…</code></td></tr>
            @endforeach
        </tbody>
    </table>
    <p class="muted"><small>{{ __('evidence.report.how_to_check') }}</small></p>
@endsection
