<x-admin.page :title="__('admin.health.title')" :lead="__('admin.health.lead')">
    <div wire:poll.15s>
        {{-- The scheduler as a whole --}}
        <section @class(['glass flex flex-wrap items-center gap-4 !rounded-2xl p-5', '!border-bad' => in_array($status, ['down']), '!border-warn' => in_array($status, ['late', 'never'])]) aria-labelledby="h-scheduler">
            <span @class(['flex size-14 shrink-0 items-center justify-center rounded-2xl', 'bg-ok/15 text-ok' => $status === 'ok', 'bg-warn/15 text-warn' => in_array($status, ['late', 'never']), 'bg-bad/15 text-bad' => $status === 'down'])>
                {!! icon_svg($status === 'ok' ? 'bx-check-circle' : 'bx-error', 'size-8') !!}
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="h-scheduler" class="text-xl font-extrabold">{{ __('admin.health.scheduler') }}: {{ __('admin.health.status.'.$status) }}</h2>
                <p class="text-ink/80">
                    @if ($beat){{ __('admin.health.last_beat', ['when' => $beat->diffForHumans(), 'time' => local_dt($beat, 'H:i:s')]) }}@else{{ __('admin.health.no_beat') }}@endif
                </p>
                @if ($status !== 'ok')<p class="mt-1 font-semibold">{{ __('admin.health.fix_'.$status) }}</p>@endif
            </div>
            <span class="tag">{{ __('admin.health.overall.'.$overall) }}</span>
        </section>

        {{-- Each job --}}
        <section class="mt-6" aria-labelledby="h-jobs">
            <h2 id="h-jobs" class="eyebrow mb-2">{{ __('admin.health.jobs') }}</h2>
            <ul class="space-y-2">
                @foreach ($tasks as $t)
                    <li class="glass flex flex-wrap items-center gap-x-4 gap-y-1 !rounded-2xl px-4 py-3">
                        <span @class(['size-3 shrink-0 rounded-full', 'bg-ok' => $t['state'] === 'ok', 'bg-bad' => $t['state'] === 'failed', 'bg-warn' => in_array($t['state'], ['late', 'never', 'waiting']), 'bg-muted' => $t['state'] === 'off'])></span>
                        <div class="min-w-0 flex-1 basis-56">
                            <p class="font-extrabold">{{ __('admin.health.tasks.'.$t['task']) }} <code class="ms-1 text-xs font-normal text-ink/60">{{ $t['task'] }}</code></p>
                            <p class="text-sm text-ink/75">
                                {{ __('admin.health.state.'.$t['state']) }}@if ($t['last']) · {{ __('admin.health.last_ok', ['when' => $t['last']->diffForHumans()]) }}@endif
                                @if ($t['ms'] !== null) · {{ $t['ms'] }} ms @endif
                            </p>
                            @if ($t['message'])<p class="text-sm font-semibold text-bad">{{ $t['message'] }}</p>@endif
                        </div>
                        <span class="text-sm text-ink/70">{{ __('admin.health.every', ['every' => $t['every'] >= 86400 ? __('admin.health.day') : ($t['every'] >= 3600 ? ($t['every'] / 3600).' h' : ($t['every'] / 60).' min')]) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    {{-- What the server provides --}}
    <section class="mt-8" aria-labelledby="h-server">
        <h2 id="h-server" class="eyebrow mb-2">{{ __('admin.health.server') }}</h2>
        <ul class="space-y-2">
            @foreach ($checks as $c)
                <li class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-4 py-2.5">
                    <span @class(['size-3 shrink-0 rounded-full', 'bg-ok' => $c['ok'], 'bg-bad' => ! $c['ok'] && empty($c['optional']), 'bg-warn' => ! $c['ok'] && ! empty($c['optional'])])></span>
                    <span class="font-bold">{{ $c['label'] }}</span>
                    @if ($c['detail'])<span class="min-w-0 flex-1 truncate text-sm text-ink/75">{{ $c['detail'] }}</span>@endif
                </li>
            @endforeach
        </ul>
    </section>

    <section class="glass mt-8 !rounded-2xl p-5" aria-labelledby="h-monitor">
        <h2 id="h-monitor" class="text-lg font-extrabold">{{ __('admin.health.monitoring') }}</h2>
        <p class="mt-1 text-ink/80">{{ $monitoring ? __('admin.health.monitoring_on') : __('admin.health.monitoring_off') }}</p>
        <p class="mt-2 text-sm text-ink/70">{{ __('admin.health.cron_hint') }}</p>
    </section>
</x-admin.page>
