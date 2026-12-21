@extends('audit.layout')

@section('content')
    <h1>{{ __('evidence.access.title') }}</h1>
    <p class="muted">{{ $company }}</p>
    <p>{{ __('evidence.access.lead') }}</p>

    <dl class="meta">
        <dt>{{ __('evidence.access.active_people') }}</dt><dd>{{ $counts['active'] }}</dd>
        <dt>{{ __('evidence.access.administrators') }}</dt><dd>{{ $counts['admins'] }}</dd>
        <dt>{{ __('evidence.access.stale') }}</dt><dd>{{ $counts['stale'] }}</dd>
        <dt>{{ __('evidence.access.inactive_with_roles') }}</dt><dd>{{ $counts['inactive_with_roles'] }}</dd>
    </dl>

    <h2>{{ __('evidence.access.people') }}</h2>
    <p class="muted"><a href="{{ route('admin.audit.access.csv') }}" class="muted">{{ __('evidence.access.csv') }}</a> · {{ __('evidence.access.legend') }}</p>
    <table>
        <thead><tr><th>{{ __('evidence.access.name') }}</th><th>{{ __('evidence.access.email') }}</th><th>{{ __('evidence.access.status') }}</th><th>{{ __('evidence.access.departments') }}</th><th>{{ __('evidence.access.roles') }}</th><th>{{ __('evidence.access.last_sign_in') }}</th></tr></thead>
        <tbody>
            @foreach ($people as $p)
                <tr>
                    <td>{{ $p['name'] }}</td><td>{{ $p['email'] }}</td><td>{{ $p['active'] ? __('evidence.access.active') : __('evidence.access.inactive') }}</td><td>{{ $p['departments'] }}</td><td>{{ $p['roles'] ?: '—' }}</td>
                    <td @class(['stale' => $p['stale']])>{{ $p['last_sign_in'] ?: __('evidence.access.never') }}@if ($p['stale']) ⚠@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>{{ __('evidence.access.roles_title') }}</h2>
    @foreach ($roles as $role)
        <p><strong>{{ $role->label() }}</strong>@if ($role->is_system) <small class="muted">({{ __('evidence.access.built_in') }})</small>@endif:
            @if ($role->isAdmin()){{ __('evidence.access.everything') }}
            @else{{ $role->grants->pluck('permission')->map(fn ($perm) => __('permissions.'.$perm) === 'permissions.'.$perm ? $perm : __('permissions.'.$perm))->implode('; ') ?: '—' }}@endif
        </p>
    @endforeach

    <div class="sign">
        <div>{{ __('evidence.access.reviewed_by') }}</div>
        <div>{{ __('evidence.access.date') }}</div>
    </div>
@endsection
