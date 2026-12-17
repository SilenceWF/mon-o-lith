@props(['title', 'lead' => null])
{{-- Frame of every administration page: heading, section tabs (only the ones this person may open), content. --}}
<div>
    <div class="mb-5">
        <p class="eyebrow !text-ink/70">{{ __('ui.nav.admin') }}</p>
        <h1 class="mt-1 text-3xl sm:text-4xl">{{ $title }}</h1>
        @if ($lead)<p class="mt-2 max-w-2xl text-ink/80">{{ $lead }}</p>@endif
    </div>

    <nav class="glass mb-6 flex gap-1 overflow-x-auto !rounded-2xl p-1.5" aria-label="{{ __('ui.nav.admin') }}">
        @foreach (\App\Support\AdminSections::for(auth()->user()) as $section)
            <a href="{{ route($section['route']) }}" wire:navigate @class(['flex shrink-0 items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-bold', 'bg-brand text-on-brand' => request()->routeIs($section['route'].'*'), 'text-ink/75 hover:bg-soft/70 hover:text-ink' => ! request()->routeIs($section['route'].'*')])
                @if (request()->routeIs($section['route'].'*')) aria-current="page" @endif>
                {!! icon_svg($section['icon'], 'size-4') !!}{{ __($section['label']) }}
            </a>
        @endforeach
    </nav>

    {{ $slot }}
</div>
