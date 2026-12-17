@extends('emails.rooms.layout', ['reason' => __('rooms.mail.reason.'.$kind), 'preheader' => $booking->title.' · '.$when.' '.$time])

@section('content')
    <h1 style="margin:0 0 6px;font-size:22px;line-height:1.25;color:#1d1520">{{ __('rooms.mail.heading.'.$kind) }}</h1>
    <p style="margin:0 0 20px;font-size:15px;line-height:1.55;color:#4d4352">{{ __('rooms.mail.lead.'.$kind) }}</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #ebe4e8;border-radius:10px;border-collapse:separate">
        @foreach ([
            __('rooms.fields.title') => $booking->title,
            __('rooms.fields.room') => $booking->room->label().($booking->room->area ? ' · '.$booking->room->area->label() : ''),
            __('rooms.fields.when') => $when.', '.$time,
            __('rooms.fields.type') => $booking->type?->label(),
            __('rooms.fields.for') => $booking->owner?->name,
            __('rooms.fields.description') => $booking->description,
            __('rooms.fields.note') => $note,
        ] as $label => $value)
            @if (filled($value))
                <tr>
                    <td style="padding:10px 14px;border-bottom:1px solid #f1ecef;font-size:13px;font-weight:700;color:#80768a;width:34%;vertical-align:top">{{ $label }}</td>
                    <td style="padding:10px 14px;border-bottom:1px solid #f1ecef;font-size:15px;color:#1d1520;vertical-align:top">{{ $value }}</td>
                </tr>
            @endif
        @endforeach
    </table>

    @if ($booking->isRecurring())
        <p style="margin:14px 0 0;font-size:13px;color:#80768a">{{ __('rooms.mail.repeating') }}</p>
    @endif
    <p style="margin:22px 0 0">
        <a href="{{ $link }}" style="display:inline-block;background:{{ $brand['primary'] }};color:{{ $brand['on_primary'] }};padding:12px 22px;border-radius:10px;font-weight:700;text-decoration:none;font-size:15px">{{ __('rooms.mail.open') }}</a>
    </p>
    <p style="margin:18px 0 0;font-size:13px;color:#80768a">{{ __('rooms.mail.calendar') }}</p>
@endsection
