<div wire:poll.visible.15s class="mx-auto max-w-xl">
    <p class="eyebrow !text-ink/70">{{ $room->area?->label() }}</p>
    <h1 class="mt-1 text-3xl sm:text-4xl">{{ $room->label() }}</h1>
    <p class="mt-1 text-ink/75">{{ __('rooms.calendar.people', ['count' => $room->capacity]) }}</p>

    @if ($message)<p class="glass mt-4 !rounded-2xl p-4 font-bold text-ok" role="status">{!! icon_svg('bx-check-circle', 'me-1 inline size-5 align-text-bottom') !!}{{ $message }}</p>@endif
    @if ($problem)<p class="glass mt-4 !rounded-2xl !border-bad p-4 font-semibold text-bad" role="alert">{{ $problem }}</p>@endif

    @if (! $me)
        <section class="glass mt-5 !rounded-2xl p-5">
            <p class="text-lg font-semibold">{{ __('rooms.checkin.door.sign_in') }}</p>
            <button type="button" class="btn-primary mt-3" @click="$dispatch('hub:signin')">{{ __('ui.auth.sign_in') }}</button>
        </section>
    @elseif ($current)
        <section class="glass mt-5 !rounded-2xl p-5" aria-labelledby="door-now">
            <h2 id="door-now" class="text-xl font-extrabold">{{ $windowOpen && $current->starts_at->isPast() ? __('rooms.checkin.door.in_use') : __('rooms.checkin.door.starts_soon') }}</h2>
            <p class="mt-1 text-lg font-semibold">{{ $current->localStart()->format('H:i') }} – {{ $current->localEnd()->format('H:i') }}@if ($canSee($current)) · {{ $current->title }}@endif</p>
            @if ($current->isCheckedIn())
                <p class="mt-3 flex items-center gap-1.5 font-bold text-ok">{!! icon_svg('bx-check-circle', 'size-5') !!}{{ __('rooms.checkin.checked_in_at', ['time' => \App\Services\Rooms\Zone::local($current->checked_in_at)->format('H:i')]) }}</p>
            @elseif ($deadline && $mayCheckIn)
                <p class="mt-2 text-ink/80">{{ __('rooms.checkin.waiting', ['time' => \App\Services\Rooms\Zone::local($deadline)->format('H:i')]) }}</p>
                <button type="button" class="btn-primary mt-3 !px-8 !py-4 text-lg" wire:click="checkIn({{ $current->id }})" wire:loading.attr="disabled">{!! icon_svg('bx-log-in', 'size-6') !!}{{ __('rooms.checkin.button') }}</button>
            @elseif ($deadline)
                <p class="mt-2 text-ink/80">{{ __('rooms.checkin.door.not_allowed') }}</p>
            @endif
        </section>
    @else
        <section class="glass mt-5 !rounded-2xl p-5" aria-labelledby="door-free">
            @if ($closed)
                <h2 id="door-free" class="text-xl font-extrabold">{{ __('rooms.checkin.door.closed') }}</h2>
                <p class="mt-1 text-ink/80">{{ __('rooms.checkin.door.hours', ['open' => $room->open_time, 'close' => $room->close_time]) }}</p>
            @else
                <h2 id="door-free" class="text-xl font-extrabold text-ok">{{ __('rooms.checkin.door.free') }}</h2>
                @if ($next)<p class="mt-1 text-ink/80">{{ __('rooms.checkin.door.free_until', ['time' => $next->localStart()->format('H:i')]) }}</p>@endif
                @if ($options !== [] && $canBook)
                    <p class="mt-3 font-semibold">{{ __('rooms.checkin.door.take_it') }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($options as $m)
                            <button type="button" class="btn-primary" wire:click="walkUp({{ $m }})" wire:loading.attr="disabled">{{ __('rooms.checkin.door.for_minutes', ['minutes' => $m]) }}</button>
                        @endforeach
                    </div>
                @elseif (! $canBook)
                    <p class="mt-2 text-ink/75">{{ __('rooms.checkin.door.cannot_book') }}</p>
                @endif
            @endif
        </section>
    @endif

    @if ($me && $current && $next)
        <p class="mt-4 text-sm text-ink/75">{{ __('rooms.display.next') }}: {{ $next->localStart()->format('H:i') }} – {{ $next->localEnd()->format('H:i') }}@if ($canSee($next)) · {{ $next->title }}@endif</p>
    @endif
    <p class="mt-6"><a class="underline" href="{{ route('rooms.index') }}" wire:navigate>{{ __('rooms.checkin.door.calendar') }}</a></p>
</div>
