@extends('emails.rooms.layout', ['reason' => __('visitors.mail.reason', ['host' => $host?->name ?? $brand['company']]), 'preheader' => $when])

@section('content')
    <h1 style="margin:0 0 6px;font-size:22px;line-height:1.25;color:#1d1520">{{ __('visitors.mail.hello', ['name' => $visitor->name]) }}</h1>
    <p style="margin:0 0 20px;font-size:15px;line-height:1.55;color:#4d4352">
        {{ $host ? __('visitors.mail.lead', ['host' => $host->name, 'company' => $brand['company']]) : __('visitors.mail.lead_nohost', ['company' => $brand['company']]) }}
    </p>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;width:100%;background:#faf8f6;border-radius:10px">
        <tr><td style="padding:14px 18px;font-size:15px;line-height:1.6;color:#1d1520">
            <strong>{{ __('visitors.mail.when') }}</strong> {{ $when }}
            @if (filled($address))<br><strong>{{ __('visitors.mail.where') }}</strong> {{ $address }}@endif
            @if (filled($visitor->purpose))<br><strong>{{ __('visitors.fields.purpose') }}:</strong> {{ $visitor->purpose }}@endif
        </td></tr>
    </table>
    @if (filled($info))
        <p style="margin:0 0 20px;font-size:15px;line-height:1.55;color:#1d1520;white-space:pre-line">{{ $info }}</p>
    @endif
    <p style="margin:0 0 10px;font-size:15px;line-height:1.55;color:#1d1520"><strong>{{ __('visitors.mail.show') }}</strong></p>
    @if ($png && isset($message))
        <p style="margin:0 0 6px"><img src="{{ $message->embedData($png, 'ticket.png', 'image/png') }}" width="200" height="200" alt="{{ __('visitors.ticket.qr_alt') }}" style="display:block;width:200px;height:200px;border:1px solid #ebe4e8;border-radius:8px"></p>
    @endif
    <p style="margin:0 0 20px;font-size:15px;line-height:1.55;color:#4d4352">{{ __('visitors.mail.code') }} <strong style="font-size:18px;letter-spacing:1px;color:#1d1520">{{ $visitor->codeLabel() }}</strong></p>
    <p style="margin:22px 0 0">
        <a href="{{ $link }}" style="display:inline-block;background:{{ $brand['primary'] }};color:{{ $brand['on_primary'] }};padding:12px 22px;border-radius:10px;font-weight:700;text-decoration:none;font-size:15px">{{ __('visitors.mail.open') }}</a>
    </p>
    <p style="margin:20px 0 0;font-size:13px;line-height:1.55;color:#80768a">{{ __('visitors.mail.privacy') }}</p>
@endsection
