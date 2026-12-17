<div wire:poll.visible.{{ max(5, (int) config('portal.live.poll_seconds', 20)) }}s>
    @include('livewire.rooms.partials.subnav', ['current' => 'approvals'])
    <h1 class="text-3xl sm:text-4xl">{{ __('rooms.nav.approvals') }}</h1>
    <p class="mt-2 max-w-2xl text-ink/80">{{ __('rooms.approvals.lead') }}</p>

    <div class="mt-5 space-y-3">
        @forelse ($groups as $g)
            @php($b = $g['first'])
            @php($s = $b->localStart())
            <article class="glass flex flex-wrap items-center gap-4 !rounded-2xl p-4" wire:key="appr-{{ $b->id }}">
                <div class="w-16 shrink-0 rounded-xl bg-warn/15 py-2 text-center">
                    <div class="text-2xl font-extrabold leading-none">{{ $s->day }}</div>
                    <div class="text-xs font-bold uppercase text-ink/65">{{ $s->locale(app()->getLocale())->isoFormat('MMM') }}</div>
                </div>
                <div class="min-w-0 flex-1">
                    <h2 class="truncate text-lg">{{ $b->title }}</h2>
                    <p class="text-sm text-ink/75">{{ $s->format('H:i') }} – {{ $b->localEnd()->format('H:i') }} · {{ $b->room->label() }} · {{ $b->owner?->name }}@if ($g['count'] > 1) · <span class="font-bold">{{ trans_choice('rooms.approvals.occurrences', $g['count'], ['count' => $g['count']]) }}</span>@endif</p>
                    @if ($b->description)<p class="mt-1 line-clamp-2 text-sm text-ink/70">{{ $b->description }}</p>@endif
                </div>
                <button type="button" class="btn-primary btn-sm" wire:click="$dispatch('booking-open', { id: {{ $b->id }}, mode: 'decide' })">{!! icon_svg('badge-check', 'size-4') !!}{{ __('rooms.approvals.review') }}</button>
            </article>
        @empty
            <div class="card text-center"><span class="avatar mx-auto !size-12">{!! icon_svg('circle-check', 'size-6') !!}</span><p class="mt-3 text-lg font-bold">{{ __('rooms.approvals.empty') }}</p></div>
        @endforelse
    </div>

    <livewire:rooms.booking-sheet />
</div>
