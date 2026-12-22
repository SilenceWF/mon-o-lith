<div wire:poll.visible.60s>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="eyebrow !text-ink/70">{{ $d['today'] ? __('myday.today') : __('myday.title') }}</p>
            <h1 class="mt-1 text-3xl capitalize sm:text-4xl">{{ $label }}</h1>
            <p class="mt-1 text-ink/80">
                @php($s = $d['summary'])
                @if (array_sum($s) === 0 && $d['overdue'] === [])
                    {{ __('myday.nothing') }}
                @else
                    {{ collect([
                        $s['decisions'] ? trans_choice('myday.s_decisions', $s['decisions'], ['count' => $s['decisions']]) : null,
                        $s['meetings'] ? trans_choice('myday.s_meetings', $s['meetings'], ['count' => $s['meetings']]) : null,
                        $s['visitors'] ? trans_choice('myday.s_visitors', $s['visitors'], ['count' => $s['visitors']]) : null,
                        $s['todos'] ? trans_choice('myday.s_todos', $s['todos'], ['count' => $s['todos']]) : null,
                    ])->filter()->implode(' · ') }}
                @endif
            </p>
        </div>
        <div class="flex items-center gap-1">
            <button type="button" class="icon-btn" wire:click="go('prev')" aria-label="{{ __('myday.prev') }}">{!! icon_svg('bx-chevron-left', 'size-5') !!}</button>
            <button type="button" class="btn-ghost btn-sm" wire:click="go('today')" @disabled($d['today'])>{{ __('myday.today') }}</button>
            <button type="button" class="icon-btn" wire:click="go('next')" aria-label="{{ __('myday.next') }}">{!! icon_svg('bx-chevron-right', 'size-5') !!}</button>
        </div>
    </div>

    <div class="mt-6 space-y-7">
        @foreach ([['decisions', 'needs_you', true], ['overdue', 'overdue', true], ['schedule', 'schedule', false], ['anytime', 'anytime', false]] as [$key, $title, $flag])
            @if ($d[$key] !== [])
                <section aria-labelledby="md-{{ $key }}">
                    <h2 id="md-{{ $key }}" @class(['eyebrow mb-2', '!text-bad' => $key === 'overdue', '!text-warn' => $key === 'decisions', '!text-ink/70' => ! in_array($key, ['overdue', 'decisions'])])>{{ __('myday.sections.'.$title) }} · {{ count($d[$key]) }}</h2>
                    <ul class="space-y-2">
                        @foreach ($d[$key] as $e)
                            <li wire:key="md-{{ $key }}-{{ $loop->index }}" class="glass flex items-center gap-3 !rounded-2xl px-4 py-3">
                                <div class="w-14 shrink-0 text-center font-extrabold tabular-nums">
                                    @if ($e['time']){{ $e['time'] }}@if ($e['until'])<span class="block text-xs font-semibold text-ink/65">{{ $e['until'] }}</span>@endif
                                    @else<span class="text-ink/50" aria-hidden="true">{!! icon_svg($e['icon'], 'mx-auto size-6') !!}</span>@endif
                                </div>
                                <a href="{{ $e['url'] }}" @if (str_starts_with($e['url'], url('/'))) wire:navigate @endif class="min-w-0 flex-1">
                                    <span class="flex items-center gap-2"><span class="truncate font-bold">{{ $e['title'] }}</span>
                                        @if ($e['time'])<span class="text-brand" aria-hidden="true">{!! icon_svg($e['icon'], 'size-4') !!}</span>@endif</span>
                                    @if (! empty($e['detail']) || ! empty($e['detail2']))
                                        <span @class(['block truncate text-sm', 'font-semibold text-bad' => ($e['tone'] ?? null) === 'bad', 'font-semibold text-warn' => ($e['tone'] ?? null) === 'warn', 'font-semibold text-ok' => ($e['tone'] ?? null) === 'ok', 'text-ink/70' => empty($e['tone'])])>{{ $e['detail'] ?? '' }}{{ ! empty($e['detail']) && ! empty($e['detail2']) ? ' · ' : '' }}{{ $e['detail2'] ?? '' }}</span>
                                    @endif
                                </a>
                                @if (isset($e['todo']))
                                    <button type="button" class="btn-ghost btn-sm shrink-0" wire:click="done({{ $e['todo'] }})">{!! icon_svg('bx-check', 'size-4') !!}{{ __('myday.tick') }}<span class="sr-only"> {{ $e['title'] }}</span></button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach

        @if ($d['decisions'] === [] && $d['overdue'] === [] && $d['schedule'] === [] && $d['anytime'] === [])
            <div class="glass !rounded-2xl p-8 text-center">
                <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-soft text-brand">{!! icon_svg('bx-sun', 'size-8') !!}</span>
                <p class="mt-3 text-lg font-extrabold">{{ $d['today'] ? __('myday.free_today') : __('myday.free_day') }}</p>
                <p class="text-ink/70">{{ __('myday.free_hint') }}</p>
            </div>
        @endif
    </div>
</div>
