{{-- Links between the visitor pages: a host's own list, and the front desk (for those who run it). --}}
@if ($desk)
    <nav class="mb-5 flex flex-wrap gap-2" aria-label="{{ __('visitors.title') }}">
        <a href="{{ route('visitors.index') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => $current === 'index'])>{!! icon_svg('bx-id-card', 'size-4') !!}{{ __('visitors.nav.mine') }}</a>
        <a href="{{ route('visitors.desk') }}" wire:navigate @class(['chip', '!border-brand !bg-brand !text-on-brand' => $current === 'desk'])>{!! icon_svg('bx-door-open', 'size-4') !!}{{ __('visitors.nav.desk') }}</a>
    </nav>
@endif
