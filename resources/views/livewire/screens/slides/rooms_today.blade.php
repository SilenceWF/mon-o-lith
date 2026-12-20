<div class="glass flex h-full flex-col justify-evenly gap-[1rem] !rounded-[1.75rem] px-[2rem] py-[1.5rem]">
    @foreach ($data['rooms'] as $room)
        @php($strip = $data['strips'][$room->id])
        <div class="grid items-center gap-[1.5rem]" style="grid-template-columns: 22rem 1fr">
            <div class="min-w-0">
                <p class="line-clamp-2 text-[1.5rem] font-extrabold leading-tight">{{ $room->label() }}</p>
                <p class="truncate text-[0.95rem] font-semibold text-ink/60">{{ $room->open_time }}–{{ $room->close_time }}</p>
            </div>
            <div class="relative h-[2rem] overflow-hidden rounded-full bg-ok/25" role="img" aria-label="{{ $room->label() }}: {{ __('rooms.board.today') }}">
                @foreach ($strip['bars'] as $bar)<span class="absolute inset-y-0 bg-bad/80" style="left: {{ $bar['left'] }}%; width: {{ $bar['width'] }}%"></span>@endforeach
                <span class="absolute inset-y-0 w-[3px] bg-ink" style="left: {{ $strip['now'] }}%"></span>
            </div>
        </div>
    @endforeach
    <p class="flex items-center gap-4 pt-1 text-[0.95rem] font-semibold text-ink/65"><span class="flex items-center gap-2"><span class="inline-block h-3 w-8 rounded-full bg-ok/40"></span>{{ __('rooms.board.free') }}</span><span class="flex items-center gap-2"><span class="inline-block h-3 w-8 rounded-full bg-bad/80"></span>{{ __('rooms.board.busy') }}</span></p>
</div>
