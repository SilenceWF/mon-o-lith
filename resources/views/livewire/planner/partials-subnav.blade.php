{{-- Links between the two pages of the planner. --}}
<nav class="mb-5 flex flex-wrap gap-2" aria-label="{{ __('planner.title') }}">
    <a href="{{ route('planner.todos') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'todos'])>{!! icon_svg('bx-check-square', 'size-4') !!}{{ __('planner.nav.todos') }}</a>
    <a href="{{ route('planner.reminders') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => ($current ?? '') === 'reminders'])>{!! icon_svg('bx-bell', 'size-4') !!}{{ __('planner.nav.reminders') }}</a>
</nav>
