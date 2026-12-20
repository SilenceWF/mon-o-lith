<meta charset="utf-8">
{{-- viewport-fit=cover lets the layout use the whole phone screen; safe-area insets keep it clear of notches. --}}
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
@isset($noindex)<meta name="robots" content="noindex, nofollow, noarchive"><meta name="referrer" content="no-referrer">@endisset
<meta name="theme-color" content="{{ \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []))['light']['header'] ?? '#3a1838' }}">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ setting('company.hub_name') ? loc(setting('company.hub_name')) : setting('company.name', config('app.product')) }}</title>
@include('partials.theme-boot')
@if ($favicon = app(\App\Support\Favicon::class)->urlOrLogo())<link rel="icon" href="{{ $favicon }}">@endif
{{-- Installable app: the manifest and the home-screen icons are drawn from the company's colour (see App\Support\PwaIcon). --}}
@php $pwaVersion = app(\App\Support\PwaIcon::class)->version(); @endphp
<link rel="manifest" href="{{ route('pwa.manifest') }}">
<link rel="apple-touch-icon" href="{{ route('pwa.icon', ['name' => 'apple-touch-icon', 'size' => 180]) }}?v={{ $pwaVersion }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
@auth
    @php $pushKey = app(\App\Services\Push\Push::class)->browserKey(); @endphp
    @if ($pushKey)<meta name="hub-push" content="{{ json_encode(['key' => $pushKey]) }}">@endif
@endauth
@if ($live = live_client())<meta name="hub-live" content='@json($live)'>@endif
@livewireStyles
@vite(['resources/css/app.css', 'resources/js/app.js'])
@include('partials.brand')
@php
    $i18n = ['saved' => __('ui.saved'), 'error' => __('ui.not_saved'), 'pushOn' => __('ui.device.enabled'), 'pushOff' => __('ui.device.disabled'), 'pushFailed' => __('ui.device.failed'), 'pushTest' => __('ui.device.test_sent'), 'quickFailed' => __('ui.quick.failed')];
@endphp
<script>
    window.__i18n = @json($i18n);
</script>
