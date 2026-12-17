{{ $mail['title'] }}

{{ $mail['intro'] }}

@foreach ($mail['facts'] as [$label, $value])
{{ $label }}: {{ $value }}
@endforeach

{{ $mail['url'] }}

--
{{ $mail['reason'] }}
