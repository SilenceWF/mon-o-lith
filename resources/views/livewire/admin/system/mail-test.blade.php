<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="margin:0;padding:24px;background:#f4f1ee;font-family:Segoe UI,Arial,sans-serif;color:#1d1520">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden">
        <tr><td style="background:{{ $brand['header'] }};padding:20px 28px;color:#ffffff;font-size:20px;font-weight:700">
            @if ($brand['logo'])<img src="{{ $message->embed($brand['logo']) }}" alt="{{ $brand['company'] }}" style="max-height:36px">@else{{ $brand['company'] }}@endif
        </td></tr>
        <tr><td style="padding:28px">
            <h1 style="margin:0 0 12px;font-size:22px">{{ $mail['title'] }}</h1>
            <p style="margin:0 0 20px;line-height:1.5">{{ $mail['intro'] }}</p>
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;font-size:14px">
                @foreach ($mail['facts'] as [$label, $value])
                    <tr><td style="padding:2px 16px 2px 0;color:#6d6370">{{ $label }}</td><td style="padding:2px 0;font-weight:600">{{ $value }}</td></tr>
                @endforeach
            </table>
            <a href="{{ $mail['url'] }}" style="display:inline-block;background:{{ $brand['primary'] }};color:{{ $brand['on_primary'] }};text-decoration:none;font-weight:700;padding:12px 20px;border-radius:10px">{{ $mail['button'] }}</a>
        </td></tr>
        <tr><td style="padding:16px 28px;background:#f6f2ef;color:#6d6370;font-size:12px">
            {{ $mail['reason'] }}@if ($brand['legal']) · {{ $brand['legal'] }}@endif
        </td></tr>
    </table>
</body>
</html>
