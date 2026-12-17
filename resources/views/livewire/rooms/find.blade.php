<div wire:poll.visible.{{ max(5, (int) config('portal.live.poll_seconds', 20)) }}s>
    @include('livewire.rooms.partials.subnav', ['current' => 'find'])
    <h1 class="text-3xl sm:text-4xl">{{ __('rooms.nav.find') }}</h1>
    <p class="mt-2 max-w-2xl text-ink/80">{{ __('rooms.find.lead') }}</p>

    <form class="glass mt-5 grid gap-4 !rounded-2xl p-5 sm:grid-cols-2 lg:grid-cols-4" wire:submit.prevent>
        <div>
            <label class="label" for="f-date">{{ __('rooms.fields.date') }}</label>
            <input id="f-date" type="date" class="field" wire:model.live="date">
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="label" for="f-start">{{ __('rooms.fields.start') }}</label>
                <select id="f-start" class="field" wire:model.live="start">@foreach ($times as $t)<option>{{ $t }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="f-end">{{ __('rooms.fields.end') }}</label>
                <select id="f-end" class="field" wire:model.live="end">@foreach ($times as $t)<option>{{ $t }}</option>@endforeach</select>
            </div>
        </div>
        <div>
            <label class="label" for="f-cap">{{ __('rooms.find.seats') }}</label>
            <input id="f-cap" type="number" min="1" class="field" wire:model.live.debounce.400ms="capacity" inputmode="numeric" placeholder="—">
        </div>
        @if ($areas->count() > 1)
            <div>
                <label class="label" for="f-area">{{ __('rooms.fields.area') }}</label>
                <select id="f-area" class="field" wire:model.live="area"><option value="">{{ __('rooms.find.any_area') }}</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->label() }}</option>@endforeach</select>
            </div>
        @endif
        @if ($equipmentOptions->isNotEmpty())
            <fieldset class="sm:col-span-2 lg:col-span-4">
                <legend class="label">{{ __('rooms.fields.equipment') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($equipmentOptions as $e)
                        <label class="chip cursor-pointer has-[:checked]:!border-brand has-[:checked]:!bg-brand has-[:checked]:!text-on-brand"><input type="checkbox" class="sr-only" wire:model.live="equipment" value="{{ $e }}">{{ __('rooms.equipment.'.$e) === 'rooms.equipment.'.$e ? $e : __('rooms.equipment.'.$e) }}</label>
                    @endforeach
                </div>
            </fieldset>
        @endif
    </form>

    <div class="mt-6" aria-live="polite">
        @if (! $valid)
            <div class="card text-ink/75">{{ __('rooms.find.invalid') }}</div>
        @elseif ($results->isEmpty())
            <div class="card text-center"><span class="avatar mx-auto !size-12">{!! icon_svg('door-closed', 'size-6') !!}</span><p class="mt-3 text-lg font-bold">{{ __('rooms.find.none') }}</p></div>
        @else
            <h2 class="eyebrow mb-3 !text-ink/70">{{ trans_choice('rooms.find.found', $results->count(), ['count' => $results->count()]) }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($results as $room)
                    <article class="glass flex flex-col gap-3 p-5" wire:key="free-{{ $room->id }}">
                        <div>
                            <h3 class="text-xl">{{ $room->label() }}</h3>
                            <p class="text-sm text-ink/70">{{ $room->area?->label() }} · {{ __('rooms.calendar.people', ['count' => $room->capacity]) }}</p>
                        </div>
                        @if ($room->blurb())<p class="text-sm text-ink/80">{{ $room->blurb() }}</p>@endif
                        @if ($room->equipment)
                            <div class="flex flex-wrap gap-1.5">@foreach ($room->equipment as $e)<span class="tag">{{ __('rooms.equipment.'.$e) === 'rooms.equipment.'.$e ? $e : __('rooms.equipment.'.$e) }}</span>@endforeach</div>
                        @endif
                        @if ($room->requires_approval)<p class="text-sm font-semibold text-warn">{!! icon_svg('hourglass', 'inline size-4') !!} {{ __('rooms.sheet.needs_approval_short') }}</p>@endif
                        <button type="button" class="btn-primary mt-auto" wire:click="$dispatch('booking-new', { room: {{ $room->id }}, start: '{{ $this->slot($start) }}', end: '{{ $this->slot($end) }}' })">{!! icon_svg('calendar-plus', 'size-4') !!}{{ __('rooms.calendar.book') }}</button>
                    </article>
                @endforeach
            </div>
        @endif
    </div>

    <livewire:rooms.booking-sheet />
</div>
