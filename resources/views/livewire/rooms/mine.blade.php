<div data-live wire:poll.visible.{{ live_poll() }}s>
    @include('livewire.rooms.partials.subnav', ['current' => 'mine'])
    <h1 class="text-3xl sm:text-4xl">{{ __('rooms.nav.mine') }}</h1>

    <div class="glass mt-5 inline-flex !rounded-xl p-1" role="tablist">
        @foreach (['upcoming', 'past'] as $t)
            <button type="button" role="tab" wire:click="setTab('{{ $t }}')" aria-selected="{{ $tab === $t ? 'true' : 'false' }}"
                @class(['min-h-9 rounded-lg px-4 text-sm font-bold', 'bg-brand text-on-brand' => $tab === $t, 'text-ink/75 hover:bg-soft/70' => $tab !== $t])>{{ __('rooms.mine.'.$t) }}</button>
        @endforeach
    </div>

    <div class="mt-5 space-y-3">
        @forelse ($bookings as $b)
            @php($s = $b->localStart())
            <article class="glass flex flex-wrap items-center gap-4 !rounded-2xl p-4" wire:key="mine-{{ $b->id }}">
                <div class="w-16 shrink-0 rounded-xl bg-soft/70 py-2 text-center">
                    <div class="text-2xl font-extrabold leading-none">{{ $s->day }}</div>
                    <div class="text-xs font-bold uppercase text-ink/65">{{ $s->locale(app()->getLocale())->isoFormat('MMM') }}</div>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="truncate text-lg">{{ $b->title }}</h2>
                        @if ($b->type)<span class="inline-block size-3 rounded-full" style="background: {{ $b->type->color }}" title="{{ $b->type->label() }}"></span>@endif
                        @if ($b->isRecurring())<span title="{{ __('rooms.sheet.repeating') }}">{!! icon_svg('bx-repeat', 'size-4 text-ink/60') !!}</span>@endif
                        @if ($b->wasReleased())<span class="tag !bg-bad/15 !text-bad">{{ __('rooms.checkin.released_tag') }}</span>
                        @elseif ($b->status !== 'confirmed')<span @class(['tag', '!bg-warn/15 !text-warn' => $b->isTentative(), '!bg-bad/15 !text-bad' => in_array($b->status, ['cancelled', 'rejected'])])>{{ __('rooms.status.'.$b->status) }}</span>@endif
                    </div>
                    <p class="text-sm text-ink/75">{{ $s->locale(app()->getLocale())->isoFormat('dddd') }} · {{ $s->format('H:i') }} – {{ $b->localEnd()->format('H:i') }} · {{ $b->room->label() }}@if ($b->room->area) · {{ $b->room->area->label() }}@endif</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($tab === 'upcoming' && ($deadline = $b->checkInDeadline()) && $checkIns->windowOpen($b))
                        <button type="button" class="btn-primary btn-sm" wire:click="checkIn({{ $b->id }})" title="{{ __('rooms.checkin.waiting', ['time' => \App\Services\Rooms\Zone::local($deadline)->format('H:i')]) }}">{!! icon_svg('bx-log-in', 'size-4') !!}{{ __('rooms.checkin.button') }}</button>
                    @elseif ($b->isCheckedIn() && $tab === 'upcoming')
                        <span class="tag !bg-ok/15 !text-ok">{!! icon_svg('bx-check', 'size-3.5') !!}{{ __('rooms.checkin.checked_in') }}</span>
                    @endif
                    <button type="button" class="btn btn-sm" wire:click="$dispatch('booking-open', { id: {{ $b->id }} })">{{ __('rooms.mine.details') }}</button>
                    @if ($tab === 'upcoming')<button type="button" class="btn-danger btn-sm" wire:click="$dispatch('booking-open', { id: {{ $b->id }}, mode: 'cancel' })">{{ __('rooms.sheet.cancel') }}</button>@endif
                </div>
            </article>
        @empty
            <div class="card text-center text-ink/75">{{ __('rooms.mine.empty_'.$tab) }}</div>
        @endforelse
    </div>

    <livewire:rooms.booking-sheet />
</div>
