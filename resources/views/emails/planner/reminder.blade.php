@extends('emails.rooms.layout', ['reason' => __('planner.mail.reason'), 'preheader' => $reminder->title])

@section('content')
    <h1 style="margin:0 0 6px;font-size:22px;line-height:1.25;color:#1d1520">{{ $reminder->title }}</h1>
    <p style="margin:0 0 20px;font-size:15px;line-height:1.55;color:#4d4352">{{ __('planner.mail.lead') }}</p>
    @if (filled($reminder->notes))
        <p style="margin:0 0 20px;font-size:15px;line-height:1.55;color:#1d1520;white-space:pre-line">{{ $reminder->notes }}</p>
    @endif
    <p style="margin:22px 0 0">
        <a href="{{ $link }}" style="display:inline-block;background:{{ $brand['primary'] }};color:{{ $brand['on_primary'] }};padding:12px 22px;border-radius:10px;font-weight:700;text-decoration:none;font-size:15px">{{ __('planner.mail.open') }}</a>
    </p>
@endsection
