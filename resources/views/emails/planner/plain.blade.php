{{ $reminder->title }}
@if (filled($reminder->notes))

{{ $reminder->notes }}
@endif

{{ __('planner.mail.open') }}: {{ $link }}

--
{{ __('rooms.mail.automatic', ['company' => $brand['company']]) }}
