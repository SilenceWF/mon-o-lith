{{ __('rooms.mail.heading.'.$kind) }}

{{ __('rooms.mail.lead.'.$kind) }}

{{ __('rooms.fields.title') }}: {{ $booking->title }}
{{ __('rooms.fields.room') }}: {{ $booking->room->label() }}
{{ __('rooms.fields.when') }}: {{ $when }}, {{ $time }}
@if ($booking->type){{ __('rooms.fields.type') }}: {{ $booking->type->label() }}
@endif
@if ($note){{ __('rooms.fields.note') }}: {{ $note }}
@endif

{{ $link }}

--
{{ __('rooms.mail.automatic', ['company' => $brand['company']]) }}
