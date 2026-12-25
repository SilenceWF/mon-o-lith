{{-- Stands on its own: there is no company behind this page to take a logo or colours from. --}}
<!DOCTYPE html>
<html lang="{{ config('portal.demo.locale') }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>mon-o-lith</title></head>
<body style="font:18px/1.5 system-ui,sans-serif;max-width:32rem;margin:18vh auto;padding:0 1.25rem">
    <h1>{{ __('demo.full_title', locale: config('portal.demo.locale')) }}</h1>
    <p>{{ __('demo.full', locale: config('portal.demo.locale')) }}</p>
</body>
</html>
