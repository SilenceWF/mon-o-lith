{{--
    The frame of every email: company header (logo or name), the content, and a footer that says
    why the reader gets it. Tables and inline styles, so Outlook shows it as designed.
    Expects $brand (App\Support\MailBrand::data()), optional $reason and $preheader.
--}}
@php
    $logoSrc = ! empty($brand['logo']) && isset($message) ? $message->embed($brand['logo']) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $brand['company'] }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f1ee;font-family:'Segoe UI',Helvetica,Arial,sans-serif;color:#1d1520;-webkit-text-size-adjust:100%">
@if (! empty($preheader))
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#f4f1ee">{{ $preheader }}</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f1ee">
    <tr><td align="center" style="padding:28px 12px">
        <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%">
            <tr><td style="background:{{ $brand['header'] }};border-radius:14px 14px 0 0;padding:18px 28px">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                    <td style="color:#ffffff;font-size:20px;font-weight:800">
                        @if ($logoSrc)
                            <img src="{{ $logoSrc }}" alt="{{ $brand['company'] }}" height="36" style="display:block;height:36px;width:auto;border:0">
                        @else
                            {{ $brand['company'] }}
                        @endif
                    </td>
                    <td align="right" style="color:#e6dbe4;font-size:12px;font-weight:600;white-space:nowrap">{{ $brand['product'] }}</td>
                </tr></table>
            </td></tr>
            <tr><td style="background:{{ $brand['primary'] }};height:4px;font-size:0;line-height:0">&nbsp;</td></tr>
            <tr><td style="background:#ffffff;padding:30px 28px 26px">
                @yield('content')
            </td></tr>
            <tr><td style="background:#faf8f6;border-top:1px solid #ebe4e8;border-radius:0 0 14px 14px;padding:16px 28px;font-size:12px;line-height:1.6;color:#80768a">
                @if (! empty($reason)){{ $reason }}<br>@endif
                {{ __('rooms.mail.automatic', ['company' => $brand['company']]) }}
                @if ($brand['contact'])<br>{{ __('rooms.mail.help') }} <a href="mailto:{{ $brand['contact'] }}" style="color:#80768a">{{ $brand['contact'] }}</a>@endif
            </td></tr>
            @if ($brand['legal'] || $brand['frameworks'])
                <tr><td align="center" style="padding:14px 0 0;font-size:11px;color:#a59ba7">{{ collect([$brand['legal'] ?? $brand['company'], $brand['frameworks']])->filter()->implode(' · ') }}</td></tr>
            @endif
        </table>
    </td></tr>
</table>
</body>
</html>
