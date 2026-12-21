{{-- Links between the pages of the module. --}}
@php($me = auth()->user())
<nav class="mb-5 flex flex-wrap gap-2" aria-label="{{ __('rooms.title') }}">
    <a href="{{ route('rooms.index') }}" wire:navigate class="chip">{!! icon_svg('bx-calendar', 'size-4') !!}{{ __('rooms.nav.calendar') }}</a>
    @if ($me)
        <a href="{{ route('rooms.find') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'find'])>{!! icon_svg('bx-search', 'size-4') !!}{{ __('rooms.nav.find') }}</a>
        <a href="{{ route('rooms.mine') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'mine'])>{!! icon_svg('bx-calendar-check', 'size-4') !!}{{ __('rooms.nav.mine') }}</a>
        @if ($me->hasPermissionAnywhere('rooms.approve'))
            <a href="{{ route('rooms.approvals') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'approvals'])>{!! icon_svg('bxs-badge-check', 'size-4') !!}{{ __('rooms.nav.approvals') }}</a>
        @endif
        @can('rooms.manage')<a href="{{ route('rooms.stickers') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'stickers'])>{!! icon_svg('bx-qr', 'size-4') !!}{{ __('rooms.nav.stickers') }}</a>@endcan
        @can('rooms.manage')<a href="{{ route('rooms.manage') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'manage'])>{!! icon_svg('bx-cog', 'size-4') !!}{{ __('rooms.nav.manage') }}</a>@endcan
    @endif
</nav>
