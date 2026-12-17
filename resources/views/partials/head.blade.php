<meta charset="utf-8">
{{-- viewport-fit=cover lets the layout use the whole phone screen; safe-area insets keep it clear of notches. --}}
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ \App\Packs\PackLoader::normaliseColors((array) setting('branding.colors', []))['light']['header'] ?? '#3a1838' }}">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ setting('company.hub_name') ? loc(setting('company.hub_name')) : setting('company.name', config('app.product')) }}</title>
@include('partials.theme-boot')
@if ($favicon = app(\App\Support\Favicon::class)->urlOrLogo())<link rel="icon" href="{{ $favicon }}">@endif
@if ($live = live_client())<meta name="hub-live" content='@json($live)'>@endif
@livewireStyles
@vite(['resources/css/app.css', 'resources/js/app.js'])
@include('partials.brand')
<script>
    window.__i18n = @json(['saved' => __('ui.saved'), 'error' => __('ui.not_saved')]);
</script>
