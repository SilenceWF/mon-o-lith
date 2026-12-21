<div>
    <a href="{{ route('onboarding.index') }}" wire:navigate class="inline-flex min-h-9 items-center gap-1 text-sm font-bold underline">{!! icon_svg('bx-left-arrow-alt', 'size-4') !!}{{ __('onboarding.show.back') }}</a>
    <h1 class="mt-2 text-3xl sm:text-4xl">{{ $o->user->name }}</h1>
    <p class="mt-1 text-ink/80">{{ __('onboarding.show.starts', ['date' => $o->start_date->format('d/m/Y')]) }} · {{ $o->manager ? __('onboarding.show.manager', ['name' => $o->manager->name]) : __('onboarding.show.no_manager') }}</p>
    <div class="mt-3 max-w-md">
        <div class="h-2.5 overflow-hidden rounded-full bg-line" aria-hidden="true"><div class="h-full rounded-full bg-brand" style="width: {{ $total ? round($done / $total * 100) : 0 }}%"></div></div>
        <p class="mt-1 text-sm font-bold" role="status">{{ __('onboarding.show.progress', ['done' => $done, 'total' => $total]) }}@if ($o->completed_at) · {{ __('onboarding.show.finished', ['date' => local_dt($o->completed_at, 'd/m/Y')]) }}@endif</p>
    </div>

    @foreach ($groups as $day => $items)
        <section class="mt-7" aria-labelledby="d-{{ $day }}">
            <h2 id="d-{{ $day }}" class="eyebrow mb-2">{{ __('onboarding.show.day', ['date' => \Carbon\Carbon::parse($day)->locale(app()->getLocale())->isoFormat('dddd D MMMM')]) }}@if ($day === $today) · {{ __('presence.today') }}@endif</h2>
            <ul class="space-y-2">
                @foreach ($items as $item)
                    <li wire:key="i-{{ $item->id }}" class="glass flex flex-wrap items-start gap-x-4 gap-y-2 !rounded-2xl px-4 py-3">
                        <input type="checkbox" id="it-{{ $item->id }}" class="mt-1 size-5 shrink-0 accent-brand" wire:change="tick({{ $item->id }}, $event.target.checked)" @checked($item->is_done) @disabled(! $item->can_tick || $item->is_auto) aria-label="{{ __('onboarding.show.tick', ['title' => $item->label()]) }}">
                        <div class="min-w-0 flex-1 basis-60">
                            <label for="it-{{ $item->id }}" @class(['font-extrabold', 'line-through opacity-70' => $item->is_done])>{{ $item->label() }}</label>
                            @if ($item->description())<p class="text-sm text-ink/80">{{ $item->description() }}</p>@endif
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink/75">
                                <span class="tag">{{ $item->owner_name }}</span>
                                @if (! $item->is_done && $item->due_on->format('Y-m-d') < $today)<span class="tag !bg-bad/15 !text-bad">{{ __('onboarding.show.overdue') }}</span>@endif
                                @if ($item->is_auto)<span class="tag !bg-ok/15 !text-ok">{{ __('onboarding.show.automatic') }}</span>
                                @elseif ($item->done_at && $item->doneBy)<span>{{ __('onboarding.show.done_by', ['name' => $item->doneBy->name, 'when' => local_dt($item->done_at, 'd/m H:i')]) }}</span>@endif
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1">
                            @if ($item->kind === 'equipment' && ! $item->is_done)
                                <span class="text-sm text-ink/70">{{ $item->category?->label() }} · {{ __('onboarding.show.equipment_hint') }}</span>
                                @can('assets.view')<a class="btn-ghost btn-sm" href="{{ route('assets.index') }}" wire:navigate>{{ __('onboarding.show.open_equipment') }}</a>@endcan
                            @elseif ($item->kind === 'room' && ! $item->is_done && $item->can_tick)
                                @if ($item->room_id && $item->room)
                                    <button type="button" class="btn-sm btn" wire:click="book({{ $item->id }})">{!! icon_svg('bx-calendar-plus', 'size-4') !!}{{ __('onboarding.show.book', ['room' => $item->room->label(), 'when' => ($item->room_time ?: '10:00')]) }}</button>
                                @else
                                    <a class="btn-ghost btn-sm" href="{{ route('rooms.index', ['date' => $item->due_on->format('Y-m-d')]) }}" wire:navigate>{{ __('onboarding.show.find_room') }}</a>
                                @endif
                            @elseif ($item->kind === 'room' && $item->is_done)
                                <span class="tag !bg-ok/15 !text-ok">{{ __('onboarding.show.booked') }}</span>
                            @endif
                            @if ($item->url)<a class="btn-ghost btn-sm" href="{{ $item->url }}" target="_blank" rel="noopener noreferrer">{{ __('onboarding.show.open_link') }}{!! icon_svg('bx-link-external', 'size-4') !!}</a>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if ($manage)
        <div class="mt-8"><button type="button" class="btn !text-bad" wire:click="cancel" wire:confirm="{{ __('onboarding.show.cancel_confirm', ['name' => $o->user->name]) }}">{{ __('onboarding.show.cancel') }}</button></div>
    @endif
</div>
