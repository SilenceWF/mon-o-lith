{{-- Links between the pages of the module. --}}
@php($me = auth()->user())
<nav class="mb-5 flex flex-wrap gap-2" aria-label="{{ __('rooms.title') }}">
    <a href="{{ route('rooms.index') }}" wire:navigate class="chip">{!! icon_svg('calendar-days', 'size-4') !!}{{ __('rooms.nav.calendar') }}</a>
    @if ($me)
        <a href="{{ route('rooms.find') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'find'])>{!! icon_svg('search', 'size-4') !!}{{ __('rooms.nav.find') }}</a>
        <a href="{{ route('rooms.mine') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'mine'])>{!! icon_svg('calendar-check', 'size-4') !!}{{ __('rooms.nav.mine') }}</a>
        @if ($me->hasPermissionAnywhere('rooms.approve'))
            <a href="{{ route('rooms.approvals') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'approvals'])>{!! icon_svg('badge-check', 'size-4') !!}{{ __('rooms.nav.approvals') }}</a>
        @endif
        @can('rooms.manage')<a href="{{ route('rooms.manage') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'manage'])>{!! icon_svg('settings-2', 'size-4') !!}{{ __('rooms.nav.manage') }}</a>@endcan
    @endif
</nav>
