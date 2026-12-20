{{-- A grid that fills the screen: 1 to 3 rooms in a row, 4 as two by two, more in rows of three or four. --}}
@php($n = $data['rooms']->count())
@php($cols = match (true) { $n <= 3 => max(1, $n), $n === 4 => 2, $n <= 6 => 3, default => 4 })
<div class="grid h-full gap-[1.25rem]" style="grid-template-columns: repeat({{ $cols }}, minmax(0, 1fr)); grid-auto-rows: minmax(0, 1fr)">
    @foreach ($data['rooms'] as $room)
        @php($st = $data['statuses'][$room->id])
        <article class="glass flex items-center gap-[1.5rem] !rounded-[1.75rem] p-[1.75rem]">
            <span @class(['size-[2.2rem] shrink-0 rounded-full', 'bg-ok' => $st['state'] === 'free', 'bg-bad' => $st['state'] === 'busy', 'bg-muted' => $st['state'] === 'closed'])></span>
            <div class="min-w-0 flex-1">
                <h3 class="line-clamp-2 text-[2.2rem] font-extrabold leading-tight">{{ $room->label() }}</h3>
                <p class="mt-1 truncate text-[1.15rem] font-semibold text-ink/65">{{ $room->area?->label() }} · {{ __('rooms.calendar.people', ['count' => $room->capacity]) }}</p>
                <p @class(['mt-3 text-[1.7rem] font-extrabold', 'text-ok' => $st['state'] === 'free', 'text-bad' => $st['state'] === 'busy', 'text-ink/70' => $st['state'] === 'closed'])>
                    @if ($st['state'] === 'busy'){{ __('rooms.board.busy_until', ['time' => local_dt($st['until'], 'H:i')]) }}
                    @elseif ($st['state'] === 'free'){{ __('rooms.board.free_until', ['time' => local_dt($st['until'], 'H:i')]) }}
                    @else{{ __('rooms.board.opens_at', ['time' => local_dt($st['until'], 'H:i')]) }}@endif
                </p>
                @if (! empty($data['titles'][$room->id]))<p class="mt-2 line-clamp-2 text-[1.3rem] font-semibold">{{ $data['titles'][$room->id] }}</p>@endif
            </div>
        </article>
    @endforeach
</div>
