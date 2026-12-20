{{ __('visitors.mail.hello', ['name' => $visitor->name]) }}

{{ $host ? __('visitors.mail.lead', ['host' => $host->name, 'company' => $brand['company']]) : __('visitors.mail.lead_nohost', ['company' => $brand['company']]) }}

{{ __('visitors.mail.when') }} {{ $when }}
@if (filled($address))
{{ __('visitors.mail.where') }} {{ $address }}
@endif
@if (filled($info))

{{ $info }}
@endif

{{ __('visitors.mail.show') }}
{{ $link }}
{{ __('visitors.mail.code') }} {{ $visitor->codeLabel() }}

{{ __('visitors.mail.privacy') }}

--
{{ __('rooms.mail.automatic', ['company' => $brand['company']]) }}
