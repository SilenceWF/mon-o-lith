{{-- Links between the pages of the module. --}}
@php($me = auth()->user())
@php($eq = app(\App\Services\Assets\Equipment::class))
<nav class="mb-5 flex flex-wrap gap-2" aria-label="{{ __('assets.title') }}">
    <a href="{{ route('assets.index') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'overview'])>{!! icon_svg('bx-grid-alt', 'size-4') !!}{{ __('assets.nav.overview') }}</a>
    <a href="{{ route('assets.mine') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'mine'])>{!! icon_svg('bx-user-check', 'size-4') !!}{{ __('assets.nav.mine') }}</a>
    @if ($eq->canSeeHistory($me))<a href="{{ route('assets.history') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'history'])>{!! icon_svg('bx-history', 'size-4') !!}{{ __('assets.nav.history') }}</a>@endif
    @if ($eq->canManage($me))<a href="{{ route('assets.deadlines') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'deadlines'])>{!! icon_svg('bx-calendar-check', 'size-4') !!}{{ __('assets.nav.deadlines') }}</a>@endif
    @if ($eq->canManage($me))<a href="{{ route('assets.labels') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'labels'])>{!! icon_svg('bx-qr', 'size-4') !!}{{ __('assets.nav.labels') }}</a>@endif
    @if ($eq->canManage($me))<a href="{{ route('assets.manage') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'manage'])>{!! icon_svg('bx-cog', 'size-4') !!}{{ __('assets.nav.manage') }}</a>@endif
</nav>
