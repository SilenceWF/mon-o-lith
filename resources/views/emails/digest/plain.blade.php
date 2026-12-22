{{ __('notifications.digest.heading', ['name' => $name]) }}

{{ __('notifications.digest.lead') }}
@if ($contents['waiting'] !== [])

{{ __('notifications.digest.waiting') }}
@foreach ($contents['waiting'] as $item)
- {!! $item['title'] !!} ({!! $item['detail'] !!}){{ $item['url'] ? ' '.$item['url'] : '' }}
@endforeach
@endif
@if ($contents['notices'] !== [])

{{ __('notifications.digest.bell') }}
@foreach ($contents['notices'] as $item)
- {!! $item['title'] !!}@if ($item['body']): {!! $item['body'] !!}@endif
@endforeach
@if ($contents['more'] > 0)
{{ trans_choice('notifications.digest.more', $contents['more'], ['count' => $contents['more']]) }}
@endif
@endif

{{ __('notifications.digest.open') }}: {{ $open }}
{{ __('notifications.digest.stop') }}: {{ $settings }}
