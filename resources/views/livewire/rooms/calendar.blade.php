@php
    $tz = \App\Services\Rooms\Zone::tz();
    $monthStart = \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $date, $tz)->startOfMonth();
@endphp
<div class="rg" data-live x-data="roomGrid" wire:poll.visible.{{ $poll }}s>
    {{-- Title and controls --}}
    <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
        <div class="min-w-0">
            <p class="eyebrow !text-ink/70">{{ __('rooms.title') }}@if ($currentArea) · {{ $currentArea->label() }}@endif</p>
            <h1 class="mt-1 text-3xl first-letter:uppercase sm:text-4xl">
                @if (in_array($mode, ['day', 'week', 'month'], true)){{ $title }}@else{{ __('rooms.board.title') }}@endif
            </h1>
        </div>

        @if (in_array($mode, ['day', 'week', 'month'], true))
            <div class="flex flex-wrap items-center gap-2">
                @if ($areas->count() > 1)
                    <label class="sr-only" for="rg-area">{{ __('rooms.fields.area') }}</label>
                    <select id="rg-area" class="field !min-h-10 !w-auto !py-0 text-sm font-bold" wire:change="setArea($event.target.value)">
                        @foreach ($areas as $a)<option value="{{ $a->id }}" @selected($a->id === $currentArea?->id)>{{ $a->label() }}</option>@endforeach
                    </select>
                @endif
                <div class="glass !rounded-xl flex items-center p-1" role="group" aria-label="{{ __('rooms.calendar.navigate') }}">
                    <button type="button" class="icon-btn !size-9" wire:click="step(-1)" aria-label="{{ __('rooms.calendar.prev') }}">{!! icon_svg('bx-chevron-left', 'size-5') !!}</button>
                    <button type="button" class="btn-ghost btn-sm" wire:click="today">{{ __('rooms.calendar.today') }}</button>
                    <button type="button" class="icon-btn !size-9" wire:click="step(1)" aria-label="{{ __('rooms.calendar.next') }}">{!! icon_svg('bx-chevron-right', 'size-5') !!}</button>
                </div>
                <div class="glass !rounded-xl flex items-center p-1" role="group" aria-label="{{ __('rooms.calendar.view') }}">
                    @foreach (['day', 'week', 'month'] as $v)
                        <button type="button" wire:click="setView('{{ $v }}')" @class(['btn-sm min-h-9 rounded-lg px-3 text-sm font-bold', 'bg-brand text-on-brand' => $mode === $v, 'text-ink/75 hover:bg-soft/70' => $mode !== $v]) @if ($mode === $v) aria-pressed="true" @endif>{{ __('rooms.calendar.view_'.$v) }}</button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- Other pages of the module --}}
    @if ($me)
        <div class="mt-4 flex flex-wrap gap-2">
            @if ($canBook)<a href="{{ route('rooms.find') }}" wire:navigate class="chip">{!! icon_svg('bx-search', 'size-4') !!}{{ __('rooms.nav.find') }}</a>@endif
            <a href="{{ route('rooms.mine') }}" wire:navigate class="chip">{!! icon_svg('bx-calendar-check', 'size-4') !!}{{ __('rooms.nav.mine') }}</a>
            @if ($me->hasPermissionAnywhere('rooms.approve'))
                <a href="{{ route('rooms.approvals') }}" wire:navigate class="chip">{!! icon_svg('bxs-badge-check', 'size-4') !!}{{ __('rooms.nav.approvals') }}@if ($pending > 0)<span class="rounded-full bg-brand px-1.5 text-xs font-extrabold text-on-brand">{{ $pending }}</span>@endif</a>
            @endif
            @can('rooms.manage')<a href="{{ route('rooms.manage') }}" wire:navigate class="chip">{!! icon_svg('bx-cog', 'size-4') !!}{{ __('rooms.nav.manage') }}</a>@endcan
            @can('rooms.export')<a href="{{ route('rooms.export', ['from' => $monthStart->format('Y-m-d'), 'to' => $monthStart->endOfMonth()->format('Y-m-d')]) }}" class="chip">{!! icon_svg('bx-spreadsheet', 'size-4') !!}{{ __('rooms.nav.export') }}</a>@endcan
        </div>
    @endif

    {{-- ── No rooms yet ──────────────────────────────────────────────────────────── --}}
    @if ($mode === 'empty')
        <div class="card mt-6 text-center">
            <span class="avatar mx-auto !size-14">{!! icon_svg('bx-lock-alt', 'size-7') !!}</span>
            <p class="mt-3 text-lg font-bold">{{ __('rooms.calendar.no_rooms') }}</p>
            @can('rooms.manage')<a href="{{ route('rooms.manage') }}" wire:navigate class="btn-primary mt-4">{{ __('rooms.calendar.no_rooms_admin') }}</a>@endcan
        </div>

    {{-- ── The board: free or busy, nothing else ────────────────────────────────── --}}
    @elseif ($mode === 'board')
        <p class="mt-3 max-w-2xl text-ink/80">{{ $me ? __('rooms.board.lead_limited') : __('rooms.board.lead') }}</p>
        <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($rooms as $r)
                @php($st = $statuses[$r->id])
                <article class="glass flex flex-col gap-4 p-5" wire:key="board-{{ $r->id }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate text-xl">{{ $r->label() }}</h2>
                            <p class="mt-0.5 text-sm text-ink/70">{{ __('rooms.calendar.people', ['count' => $r->capacity]) }}@if ($r->equipment) · {{ collect($r->equipment)->map(fn ($e) => __('rooms.equipment.'.$e) === 'rooms.equipment.'.$e ? $e : __('rooms.equipment.'.$e))->implode(', ') }}@endif</p>
                        </div>
                        <span @class(['rounded-full px-3 py-1 text-sm font-extrabold', 'bg-ok/15 text-ok' => $st['state'] === 'free', 'bg-bad/15 text-bad' => $st['state'] === 'busy', 'bg-soft text-muted' => $st['state'] === 'closed'])>{{ __('rooms.board.'.$st['state']) }}</span>
                    </div>
                    <p class="text-lg font-bold">
                        @if ($st['state'] === 'busy'){{ __('rooms.board.busy_until', ['time' => local_dt($st['until'], 'H:i')]) }}
                        @elseif ($st['state'] === 'free'){{ __('rooms.board.free_until', ['time' => local_dt($st['until'], 'H:i')]) }}
                        @else{{ __('rooms.board.opens_at', ['time' => local_dt($st['until'], 'H:i')]) }}@endif
                    </p>
                    {{-- Today as a bar from opening to closing: busy stretches, nothing about what they are. --}}
                    <div>
                        <div class="relative h-3 overflow-hidden rounded-full bg-ok/25" role="img" aria-label="{{ __('rooms.board.today') }}">
                            @foreach ($bars[$r->id] as $bar)
                                <span class="absolute inset-y-0 bg-bad/80" style="left: {{ $bar['left'] }}%; width: {{ $bar['width'] }}%"></span>
                            @endforeach
                        </div>
                        <div class="mt-1 flex justify-between text-xs font-semibold text-ink/60"><span>{{ $r->open_time }}</span><span>{{ $r->close_time }}</span></div>
                    </div>
                </article>
            @endforeach
        </div>
        @unless ($me)
            <div class="glass mt-5 flex flex-wrap items-center justify-between gap-3 !rounded-2xl px-5 py-4">
                <p class="font-semibold">{{ __('rooms.board.sign_in_lead') }}</p>
                <button type="button" class="btn-primary btn-sm" @click="$dispatch('hub:signin')">{{ __('rooms.board.sign_in') }}</button>
            </div>
        @endunless

    {{-- ── Day and week: rooms (or days) as columns ─────────────────────────────── --}}
    @elseif (in_array($mode, ['day', 'week'], true))
        <div class="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1fr)_17rem]" x-data="{ r: {{ $columns[0]['room']->id }} }">
            <div class="min-w-0">
                @if ($mode === 'day' && count($columns) > 1)
                    <div class="mb-3 flex gap-2 overflow-x-auto md:hidden" role="tablist" aria-label="{{ __('rooms.calendar.pick_room') }}">
                        @foreach ($columns as $col)
                            <button type="button" class="chip shrink-0" :class="r === {{ $col['room']->id }} ? '!bg-brand !text-on-brand !border-brand' : ''" @click="r = {{ $col['room']->id }}" role="tab">{{ $col['room']->label() }}</button>
                        @endforeach
                    </div>
                @endif
                @if ($mode === 'week')
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <label class="text-sm font-bold" for="rg-room">{{ __('rooms.fields.room') }}</label>
                        <select id="rg-room" class="field !min-h-10 !w-auto !py-0 text-sm font-bold" wire:change="setRoom($event.target.value)">
                            @foreach ($rooms as $r)<option value="{{ $r->id }}" @selected($r->id === $focus?->id)>{{ $r->label() }}</option>@endforeach
                        </select>
                    </div>
                @endif

                <div class="glass !rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto">
                        <div class="rg-head" style="--cols: {{ count($columns) }}; @if ($mode === 'week') --col-min: 6.25rem; @endif">
                            <div></div>
                            @foreach ($columns as $col)
                                <div class="rg-headcell" wire:key="head-{{ $col['key'] }}" @if ($mode === 'day') :class="r !== {{ $col['room']->id }} && 'max-md:hidden'" @endif>
                                    @if ($mode === 'day')
                                        <div class="truncate">{{ $col['room']->label() }}</div>
                                        <div class="text-xs font-semibold text-ink/60">{{ __('rooms.calendar.people', ['count' => $col['room']->capacity]) }}</div>
                                    @else
                                        <div @class(['text-brand-dark dark:text-brand' => $col['today']])>{{ $col['heading'] }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="rg-body" @if ($mode === 'week') data-week @endif style="--cols: {{ count($columns) }}; @if ($mode === 'week') --col-min: 6.25rem; @endif"
                            @pointerdown="down($event)" @pointermove.window="move($event)" @pointerup.window="up($event)" @pointercancel.window="stopDrag()" @keydown.escape.window="stopDrag()" @click="click($event)" @keydown="key($event)">
                            <div class="rg-times" aria-hidden="true">
                                @for ($m = $grid['start']; $m < $grid['end']; $m += $grid['res'])
                                    <div @class(['rg-time', 'rg-time-half' => $m % 60 !== 0])>{{ \App\Services\Rooms\Zone::hhmm($m) }}</div>
                                @endfor
                            </div>
                            @foreach ($columns as $col)
                                <div class="rg-col" data-col wire:key="col-{{ $col['key'] }}" @if ($mode === 'day') :class="r !== {{ $col['room']->id }} && 'max-md:hidden'" @endif style="height: calc(var(--row-h) * {{ $grid['rows'] }})">
                                    @foreach ($col['slots'] as $slot)
                                        <button type="button" class="rg-slot" data-slot data-room="{{ $col['room']->id }}" data-start="{{ $slot['start'] }}" data-end="{{ $slot['end'] }}" @if ($slot['hour']) data-hour="1" @endif @if ($slot['past']) data-past @endif @if ($slot['closed']) data-closed @endif
                                            @disabled(! $slot['enabled']) tabindex="{{ $slot['enabled'] ? 0 : -1 }}"
                                            aria-label="{{ $col['room']->label() }}, {{ $col['date'] }} {{ $slot['label'] }}@if ($slot['enabled']) — {{ __('rooms.calendar.book') }}@endif"></button>
                                    @endforeach
                                    @foreach ($col['blocks'] as $b)
                                        @php($style = 'top: calc(var(--row-h) * '.$b['top'].'); height: calc(var(--row-h) * '.$b['span'].' - 2px);'.($b['color'] ? ' background: '.$b['color'].'; color: '.$b['ink'].';' : ''))
                                        @if ($b['id'])
                                            <button type="button" class="rg-ev" style="{{ $style }}" @if ($b['span'] <= 1.2) data-short @endif @if ($b['tentative']) data-tentative @endif @if ($b['mine']) data-mine @endif
                                                @if ($b['movable']) data-movable data-id="{{ $b['id'] }}" data-room="{{ $b['room'] }}" data-start="{{ $b['start'] }}" data-minutes="{{ $b['minutes'] }}" aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown Alt+ArrowLeft Alt+ArrowRight" @endif
                                                wire:key="ev-{{ $b['id'] }}" wire:click="$dispatch('booking-open', { id: {{ $b['id'] }} })" title="{{ $b['time'] }} · {{ $b['title'] }}">
                                                <span class="rg-ev-title font-extrabold">{{ $b['title'] }}</span>
                                                <span class="rg-ev-time shrink-0 opacity-80">{{ $b['time'] }}</span>
                                                @if ($b['recurring'])<span class="inline-block align-middle" title="{{ __('rooms.sheet.repeating') }}">{!! icon_svg('bx-repeat', 'size-3.5') !!}</span>@endif
                                                @if ($b['movable'])<span class="rg-ev-grip" data-grip aria-hidden="true"></span>@endif
                                            </button>
                                        @else
                                            <div class="rg-ev" data-busy style="{{ $style }}" @if ($b['span'] <= 1.2) data-short @endif @if ($b['tentative']) data-tentative @endif wire:key="busy-{{ $col['key'] }}-{{ $b['top'] }}">
                                                <span class="rg-ev-title font-extrabold">{{ $b['title'] }}</span> <span class="rg-ev-time shrink-0 opacity-80">{{ $b['time'] }}</span>
                                            </div>
                                        @endif
                                    @endforeach
                                    @if ($col['now'] !== null)<div class="rg-now" style="top: calc(var(--row-h) * {{ $col['now'] }})" aria-hidden="true"></div>@endif
                                    <div class="rg-sel-layer" wire:ignore data-sel></div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                @if ($canBook)<p class="mt-2 text-sm text-ink/65">{{ __('rooms.calendar.hint') }} {{ __('rooms.calendar.move_hint') }}</p>@endif
            </div>

            @include('livewire.rooms.partials.sidebar')
        </div>

    {{-- ── Month ─────────────────────────────────────────────────────────────────── --}}
    @else
        <div class="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1fr)_17rem]">
            <div class="glass !rounded-2xl overflow-hidden">
                <div class="grid grid-cols-7 border-b border-line/70 bg-surface/50 text-center text-xs font-extrabold uppercase tracking-wide text-ink/70">
                    @foreach ($weekdays as $wd)<div class="py-2">{{ $wd }}</div>@endforeach
                </div>
                @foreach ($weeks as $week)
                    <div class="grid grid-cols-7" wire:key="week-{{ $week[0]['date'] }}">
                        @foreach ($week as $cell)
                            <button type="button" wire:click="openDay('{{ $cell['date'] }}')" wire:key="day-{{ $cell['date'] }}"
                                @class(['min-h-24 border-b border-s border-line/60 p-1.5 text-start align-top transition hover:bg-brand/10 sm:min-h-28', 'opacity-45' => ! $cell['inMonth'], 'bg-brand/10' => $cell['today']])>
                                <span @class(['inline-flex size-6 items-center justify-center rounded-full text-sm font-bold', 'bg-brand text-on-brand' => $cell['today']])>{{ $cell['day'] }}</span>
                                <span class="mt-1 block space-y-0.5">
                                    @foreach ($cell['items'] as $item)
                                        <span class="flex items-center gap-1 truncate rounded px-1 text-xs font-semibold" style="background: color-mix(in srgb, {{ $item['color'] ?? 'var(--muted)' }} 35%, transparent)"><span class="shrink-0 tabular-nums opacity-75">{{ $item['time'] }}</span><span class="truncate">{{ $item['title'] }}</span></span>
                                    @endforeach
                                    @if ($cell['more'] > 0)<span class="block px-1 text-xs font-bold text-ink/65">{{ __('rooms.calendar.more', ['count' => $cell['more']]) }}</span>@endif
                                </span>
                            </button>
                        @endforeach
                    </div>
                @endforeach
            </div>
            @include('livewire.rooms.partials.sidebar')
        </div>
    @endif

    <livewire:rooms.booking-sheet />
</div>
