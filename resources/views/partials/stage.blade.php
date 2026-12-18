{{-- The customisable background. It lives outside the page content (and is @persist-ed) so it never flashes while
     navigating; resources/js/appearance.js updates it in place when the person picks another one.
     The style carries the CSS variables from App\Support\Backgrounds (see its class comment for the contrast rules). --}}
@php($stage = app(\App\Support\Backgrounds::class)->resolve(auth()->user()))
@persist('stage')
    @include('partials.glass-defs')
    <div id="stage" aria-hidden="true" data-drift="{{ $stage['drift'] ? 'on' : 'off' }}"
        data-fade-light="{{ $stage['base']['light'] }}" data-fade-dark="{{ $stage['base']['dark'] }}"
        style="{{ $stage['style'] }}"></div>
@endpersist
