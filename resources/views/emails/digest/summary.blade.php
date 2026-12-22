@extends('emails.rooms.layout', ['reason' => __('notifications.digest.reason'), 'preheader' => __('notifications.digest.lead')])

@section('content')
    <h1 style="margin:0 0 6px;font-size:22px;line-height:1.25;color:#1d1520">{{ __('notifications.digest.heading', ['name' => $name]) }}</h1>
    <p style="margin:0 0 20px;font-size:15px;line-height:1.55;color:#4d4352">{{ __('notifications.digest.lead') }}</p>

    @if ($contents['waiting'] !== [])
        <h2 style="margin:0 0 8px;font-size:16px;color:#1d1520">{{ __('notifications.digest.waiting') }}</h2>
        @foreach ($contents['waiting'] as $item)
            <p style="margin:0 0 12px;font-size:15px;line-height:1.45;color:#1d1520">
                @if ($item['url'])<a href="{{ $item['url'] }}" style="color:#1d1520;font-weight:700">{{ $item['title'] }}</a>@else<strong>{{ $item['title'] }}</strong>@endif<br>
                <span style="color:#4d4352">{{ $item['detail'] }}</span>
            </p>
        @endforeach
    @endif

    @if ($contents['notices'] !== [])
        <h2 style="margin:18px 0 8px;font-size:16px;color:#1d1520">{{ __('notifications.digest.bell') }}</h2>
        @foreach ($contents['notices'] as $item)
            <p style="margin:0 0 12px;font-size:15px;line-height:1.45;color:#1d1520">
                @if ($item['url'])<a href="{{ $item['url'] }}" style="color:#1d1520;font-weight:700">{{ $item['title'] }}</a>@else<strong>{{ $item['title'] }}</strong>@endif
                @if ($item['body'])<br><span style="color:#4d4352">{{ $item['body'] }}</span>@endif
            </p>
        @endforeach
        @if ($contents['more'] > 0)<p style="margin:0 0 12px;font-size:14px;color:#4d4352">{{ trans_choice('notifications.digest.more', $contents['more'], ['count' => $contents['more']]) }}</p>@endif
    @endif

    <p style="margin:22px 0 0">
        <a href="{{ $open }}" style="display:inline-block;background:{{ $brand['primary'] }};color:{{ $brand['on_primary'] }};padding:12px 22px;border-radius:10px;font-weight:700;text-decoration:none;font-size:15px">{{ __('notifications.digest.open') }}</a>
    </p>
    <p style="margin:18px 0 0;font-size:13px;color:#6b6070"><a href="{{ $settings }}" style="color:#6b6070">{{ __('notifications.digest.stop') }}</a></p>
@endsection
