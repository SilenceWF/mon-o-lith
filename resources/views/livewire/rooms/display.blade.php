<div wire:poll.15s>
    @if (! $room)
        <div class="glass-strong mx-auto max-w-lg p-10 text-center">
            <span class="avatar mx-auto !size-14">{!! icon_svg('bx-unlink', 'size-7') !!}</span>
            <h1 class="mt-4 text-3xl">{{ __('rooms.display.invalid') }}</h1>
            <p class="mt-2 text-ink/75">{{ __('rooms.display.invalid_lead') }}</p>
        </div>
    @else
        @php($state = $status['state'])
        <div class="glass-strong rd-state overflow-hidden !rounded-[2rem]">
            <div class="flex flex-wrap items-start justify-between gap-4 px-8 pt-8">
                <div class="min-w-0">
                    <p class="eyebrow !text-ink/70">{{ $room->area?->label() }}</p>
                    <h1 class="mt-1 break-words text-4xl sm:text-6xl">{{ $room->label() }}</h1>
                    <p class="mt-1 text-lg font-semibold text-ink/70">{{ __('rooms.calendar.people', ['count' => $room->capacity]) }}</p>
                </div>
                <div class="text-end" x-data="{ now: new Date() }" x-init="setInterval(() => now = new Date(), 1000)">
                    <div class="text-5xl font-extrabold tabular-nums sm:text-7xl" x-text="now.toLocaleTimeString('{{ app()->getLocale() === 'el' ? 'el-GR' : 'en-GB' }}', { hour: '2-digit', minute: '2-digit', timeZone: @js($tz) })">--:--</div>
                    <div class="mt-1 text-lg font-semibold text-ink/70" x-text="now.toLocaleDateString('{{ app()->getLocale() === 'el' ? 'el-GR' : 'en-GB' }}', { weekday: 'long', day: 'numeric', month: 'long', timeZone: @js($tz) })"></div>
                </div>
            </div>

            <div @class(['mx-8 mt-8 rounded-[1.5rem] px-8 py-10 sm:py-14', 'bg-ok/20 text-ok' => $state === 'free', 'bg-bad/20 text-bad' => $state === 'busy', 'bg-soft text-ink' => $state === 'closed'])>
                <div class="text-5xl font-extrabold sm:text-8xl">{{ __('rooms.board.'.$state) }}</div>
                <div class="mt-3 text-2xl font-bold sm:text-4xl">
                    @if ($state === 'busy'){{ __('rooms.display.until', ['time' => local_dt($status['until'], 'H:i')]) }}
                    @elseif ($state === 'free'){{ __('rooms.display.until', ['time' => local_dt($status['until'], 'H:i')]) }}
                    @else{{ __('rooms.board.opens_at', ['time' => local_dt($status['until'], 'H:i')]) }}@endif
                </div>
                @if ($titles && $current)<div class="mt-4 text-xl font-semibold text-ink sm:text-3xl">{{ $current->title }}</div>@endif
            </div>

            <div class="px-8 pb-8 pt-6">
                @if ($status['next'])
                    <p class="text-xl font-bold sm:text-2xl">{{ __('rooms.display.next') }}: {{ local_dt($status['next']['start'], 'H:i') }} – {{ local_dt($status['next']['end'], 'H:i') }}@if ($titles && $next) · {{ $next->title }}@endif</p>
                @elseif ($state !== 'closed')
                    <p class="text-xl font-bold text-ink/75 sm:text-2xl">{{ __('rooms.display.nothing_more') }}</p>
                @endif

                <div class="mt-5">
                    <div class="relative h-4 overflow-hidden rounded-full bg-ok/25" role="img" aria-label="{{ __('rooms.board.today') }}">
                        @foreach ($bars as $bar)<span class="absolute inset-y-0 bg-bad/80" style="left: {{ $bar['left'] }}%; width: {{ $bar['width'] }}%"></span>@endforeach
                        <span class="absolute inset-y-0 w-0.5 bg-ink" style="left: {{ $nowPercent }}%"></span>
                    </div>
                    <div class="mt-1 flex justify-between text-sm font-semibold text-ink/60"><span>{{ $room->open_time }}</span><span>{{ $room->close_time }}</span></div>
                </div>

                @if ($door)
                    <div class="mt-6 flex items-center gap-5">
                        <div class="w-28 shrink-0 rounded-xl bg-white p-1.5 sm:w-36 [&_svg]:h-auto [&_svg]:w-full">{!! $door !!}</div>
                        <div class="min-w-0">
                            <p class="text-xl font-extrabold sm:text-2xl">{{ __('rooms.checkin.display.scan') }}</p>
                            @if ($waitingUntil)<p class="mt-1 text-lg font-bold text-warn">{{ __('rooms.checkin.display.waiting', ['time' => $waitingUntil]) }}</p>@endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
