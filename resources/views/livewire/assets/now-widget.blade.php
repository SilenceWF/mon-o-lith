<section class="glass !rounded-3xl p-5" wire:poll.visible.{{ $poll }}s aria-label="{{ __('assets.widget.title') }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 text-lg font-extrabold">{!! icon_svg('bx-laptop', 'size-5') !!}{{ __('assets.widget.title') }}</h2>
        <a href="{{ route('assets.index') }}" wire:navigate class="btn-ghost btn-sm">{{ __('assets.widget.open') }}{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</a>
    </div>
    @if ($rows->isEmpty())
        <p class="mt-3 text-ink/70">{{ __('assets.widget.none') }}</p>
    @else
        <ul class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($rows as $r)
                <li class="flex items-center gap-3 rounded-xl bg-soft/70 px-3 py-2" wire:key="aw-{{ $r['category']->id }}">
                    <span class="text-brand">{!! icon_svg($r['category']->icon, 'size-6') !!}</span>
                    <div class="min-w-0"><p class="truncate font-bold">{{ $r['category']->label() }}</p><p class="text-sm {{ $r['free'] ? 'font-semibold text-ok' : 'font-semibold text-bad' }}">{{ __('assets.free_of', ['free' => $r['free'], 'total' => $r['total']]) }}</p></div>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($attention > 0)
        <a href="{{ route('assets.deadlines', ['show' => 'soon']) }}" wire:navigate class="mt-3 inline-flex min-h-9 items-center gap-2 rounded-full bg-warn/15 px-3 text-sm font-extrabold text-warn">{!! icon_svg('bx-calendar-exclamation', 'size-4') !!}{{ trans_choice('assets.widget.deadlines', $attention, ['count' => $attention]) }}</a>
    @endif
    @if ($mine->isNotEmpty())
        <p class="eyebrow mt-4">{{ __('assets.widget.you_have') }}</p>
        <ul class="mt-1 flex flex-wrap gap-2">
            @foreach ($mine as $loan)
                <li wire:key="am-{{ $loan->id }}"><a href="{{ route('assets.mine') }}" wire:navigate @class(['chip', '!border-bad !text-bad' => $loan->isOverdue()])>{{ $loan->asset->name }}@if ($loan->isOverdue()) · {{ __('assets.state.overdue') }}@endif</a></li>
            @endforeach
        </ul>
    @endif
</section>
