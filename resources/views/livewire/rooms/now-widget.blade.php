<section class="glass !rounded-3xl p-5" data-live wire:poll.visible.{{ $poll }}s aria-label="{{ __('rooms.widget.title') }}">
    <div class="mb-3 flex items-center justify-between gap-3">
        <h2 class="flex items-center gap-2 text-lg">{!! icon_svg('bx-calendar', 'size-5') !!}{{ __('rooms.widget.title') }}</h2>
        <a href="{{ route('rooms.index') }}" wire:navigate class="btn-ghost btn-sm">{{ __('rooms.widget.open') }}{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</a>
    </div>

    @if ($rooms->isEmpty())
        <p class="text-ink/70">{{ __('rooms.calendar.no_rooms') }}</p>
    @else
        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($rooms as $room)
                @php($st = $statuses[$room->id])
                <a href="{{ route('rooms.index') }}" wire:navigate wire:key="now-{{ $room->id }}" class="flex items-center gap-3 rounded-2xl bg-surface/55 px-3 py-2.5 transition hover:bg-surface/80">
                    <span @class(['size-3 shrink-0 rounded-full', 'bg-ok' => $st['state'] === 'free', 'bg-bad' => $st['state'] === 'busy', 'bg-muted' => $st['state'] === 'closed'])></span>
                    <span class="min-w-0">
                        <span class="block truncate font-bold">{{ $room->label() }}</span>
                        <span class="block truncate text-xs font-semibold text-ink/65">
                            @if ($st['state'] === 'busy'){{ __('rooms.board.busy_until', ['time' => local_dt($st['until'], 'H:i')]) }}
                            @elseif ($st['state'] === 'free'){{ __('rooms.board.free_until', ['time' => local_dt($st['until'], 'H:i')]) }}
                            @else{{ __('rooms.board.opens_at', ['time' => local_dt($st['until'], 'H:i')]) }}@endif
                        </span>
                    </span>
                </a>
            @endforeach
        </div>
    @endif

    @if ($mine->isNotEmpty())
        <h3 class="eyebrow mb-2 mt-4 !text-ink/70">{{ __('rooms.widget.mine_today') }}</h3>
        <ul class="space-y-1.5">
            @foreach ($mine as $b)
                <li wire:key="mine-{{ $b->id }}" class="flex items-center gap-2">
                    <a href="{{ route('rooms.index', ['date' => $b->localStart()->format('Y-m-d')]) }}" wire:navigate class="flex min-w-0 flex-1 items-center gap-3 rounded-xl px-3 py-2 text-start hover:bg-surface/60">
                        <span class="font-extrabold tabular-nums">{{ $b->localStart()->format('H:i') }}</span><span class="truncate font-semibold">{{ $b->title }}</span><span class="ms-auto shrink-0 text-sm text-ink/65">{{ $b->room->label() }}</span>
                    </a>
                    @if ($b->checkInDeadline() && $checkIns->windowOpen($b))<button type="button" class="btn-primary btn-sm shrink-0" wire:click="checkIn({{ $b->id }})">{!! icon_svg('bx-log-in', 'size-4') !!}{{ __('rooms.checkin.button') }}</button>@endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
