<div wire:poll.visible.{{ max(30, (int) config('portal.live.poll_seconds', 20) * 3) }}s>
<x-admin.page :title="__('admin.audit.title')" :lead="__('admin.audit.lead')">

    {{-- Integrity of the hash chain --}}
    <div @class(['glass mb-5 flex flex-wrap items-center justify-between gap-3 !rounded-2xl px-5 py-4', 'border-bad/50' => $integrity && ! $integrity['ok']]) role="status">
        <p @class(['flex items-center gap-2 font-semibold', 'text-ok' => $integrity && $integrity['ok'], 'text-bad' => $integrity && ! $integrity['ok'], 'text-ink/80' => ! $integrity])>
            {!! icon_svg($integrity ? ($integrity['ok'] ? 'bx-check-shield' : 'bx-shield-x') : 'shield-question', 'size-5 shrink-0') !!}
            <span>
                @if (! $integrity)
                    {{ __('admin.audit.not_verified') }}
                @elseif ($integrity['ok'])
                    {{ __('admin.settings.integrity_ok') }}
                @else
                    {{ __('admin.settings.integrity_broken', ['id' => $integrity['broken']]) }}
                @endif
                @if ($integrity)<span class="block text-sm font-normal text-ink/70">{{ __('admin.audit.verified_at', ['when' => local_dt($integrity['at'], 'd/m/Y H:i')]) }}</span>@endif
            </span>
        </p>
        <button type="button" class="btn btn-sm" wire:click="verify" wire:loading.attr="disabled" wire:target="verify">{!! icon_svg('bx-check-shield', 'size-4') !!}{{ __('admin.audit.verify') }}</button>
    </div>

    {{-- Filters --}}
    <form class="glass mb-5 grid gap-3 !rounded-2xl p-4 sm:grid-cols-2 lg:grid-cols-6 lg:items-end" wire:submit.prevent>
        <div class="lg:col-span-2">
            <label class="label" for="q">{{ __('admin.audit.search') }}</label>
            <input id="q" type="search" wire:model.live.debounce.350ms="search" class="field" placeholder="{{ __('admin.audit.search_placeholder') }}" autocomplete="off">
        </div>
        <div>
            <label class="label" for="area">{{ __('admin.audit.area') }}</label>
            <select id="area" wire:model.live="area" class="field">
                <option value="">{{ __('admin.audit.all_actions') }}</option>
                @foreach ($areas as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label" for="actor">{{ __('evidence.page.person') }}</label>
            <select id="actor" wire:model.live="actor" class="field">
                <option value="">{{ __('admin.audit.everyone') }}</option>
                @foreach ($actors as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="label" for="from">{{ __('admin.audit.from') }}</label>
            <input id="from" type="date" wire:model.live="from" class="field">
        </div>
        <div>
            <label class="label" for="to">{{ __('admin.audit.to') }}</label>
            <input id="to" type="date" wire:model.live="to" class="field">
        </div>
        <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-6">
            <span class="text-sm font-bold text-ink/75">{{ __('evidence.page.periods') }}:</span>
            @foreach (['this_month', 'last_month', 'last_quarter', 'this_year'] as $p)
                <button type="button" class="chip" wire:click="period('{{ $p }}')">{{ __('evidence.page.'.$p) }}</button>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-6">
            <button type="button" class="btn btn-sm" wire:click="export('evidence')" wire:loading.attr="disabled" wire:target="export" title="{{ __('evidence.page.evidence_hint') }}">{!! icon_svg('bx-check-shield', 'size-4') !!}{{ __('evidence.page.evidence') }}</button>
            <a class="btn btn-sm" href="{{ route('admin.audit.report', $query) }}" target="_blank" rel="noopener">{!! icon_svg('bx-printer', 'size-4') !!}{{ __('evidence.page.report') }}</a>
            <button type="button" class="btn btn-sm" wire:click="export('xlsx')" wire:loading.attr="disabled" wire:target="export">{!! icon_svg('bx-spreadsheet', 'size-4') !!}Excel</button>
            <button type="button" class="btn btn-sm" wire:click="export('csv')" wire:loading.attr="disabled" wire:target="export">{!! icon_svg('bx-file', 'size-4') !!}CSV</button>
            @can('users.view')<a class="btn btn-sm" href="{{ route('admin.audit.access') }}" target="_blank" rel="noopener">{!! icon_svg('bx-id-card', 'size-4') !!}{{ __('evidence.page.access') }}</a>@endcan
            @if ($filtered)
                <button type="button" class="btn-ghost btn-sm" wire:click="clearFilters">{!! icon_svg('bx-x', 'size-4') !!}{{ __('admin.audit.clear') }}</button>
            @endif
            <span class="ms-auto text-sm text-ink/70">{{ __('admin.audit.count', ['count' => number_format($logs->total(), 0, ',', '.')]) }}</span>
        </div>
    </form>

    {{-- The trail --}}
    <div class="glass !rounded-2xl">
        <div class="overflow-x-auto rounded-2xl">
        <table class="w-full text-sm [&_td]:px-4 [&_td]:py-3 [&_td]:align-top [&_th]:px-4 [&_th]:py-3 [&_th]:text-start [&_th]:text-xs [&_th]:font-extrabold [&_th]:tracking-wide [&_th]:text-muted [&_th]:uppercase [&_tbody_tr]:border-t [&_tbody_tr]:border-line/60">
            <thead>
                <tr>
                    <th>#</th><th>{{ __('admin.audit.when') }}</th><th>{{ __('admin.audit.action') }}</th><th>{{ __('admin.audit.actor') }}</th><th>{{ __('admin.audit.target') }}</th><th>IP</th><th>{{ __('admin.audit.details') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr wire:key="log-{{ $log->id }}" x-data="{ open: false }">
                        <td class="text-muted tabular-nums">{{ $log->id }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ local_dt($log->created_at, 'd/m/Y H:i:s') }}</td>
                        <td>
                            <span class="font-bold">{{ $labels[$log->action] }}</span>
                            @if ($labels[$log->action] !== $log->action)<br><code class="text-xs text-muted">{{ $log->action }}</code>@endif
                        </td>
                        <td>{{ $log->actor?->name ?? '—' }}</td>
                        <td>{{ $log->target?->name ?? ($log->subject_type ? $log->subject_type.' #'.$log->subject_id : '') }}</td>
                        <td class="whitespace-nowrap text-ink/70">{{ $log->ip_address }}</td>
                        <td class="max-w-md">
                            @if ($log->metadata)
                                <button type="button" class="inline-flex min-h-9 items-center gap-1 text-xs font-bold text-ink/80 underline-offset-2 hover:underline" @click="open = !open" :aria-expanded="open">
                                    <span x-show="!open">{!! icon_svg('bx-chevron-right', 'size-4') !!}</span><span x-show="open" x-cloak>{!! icon_svg('bx-chevron-down', 'size-4') !!}</span>
                                    {{ __('admin.audit.details') }}
                                </button>
                                <pre x-show="open" x-cloak class="mt-1 max-h-60 overflow-auto rounded-lg bg-soft/70 p-3 text-xs break-words whitespace-pre-wrap">{{ json_encode($log->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="!py-10 text-center text-ink/70">{{ __('admin.audit.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    @if ($logs->hasPages())
        <nav class="mt-5 flex items-center justify-between gap-3" aria-label="{{ __('admin.audit.pages') }}">
            <button type="button" class="btn btn-sm" wire:click="previous" @disabled($logs->onFirstPage())>{!! icon_svg('bx-chevron-left', 'size-4') !!}{{ __('admin.audit.newer') }}</button>
            <span class="text-sm text-ink/75">{{ __('admin.audit.page_of', ['page' => $logs->currentPage(), 'pages' => $logs->lastPage()]) }}</span>
            <button type="button" class="btn btn-sm" wire:click="next" @disabled(! $logs->hasMorePages())>{{ __('admin.audit.older') }}{!! icon_svg('bx-chevron-right', 'size-4') !!}</button>
        </nav>
    @endif
</x-admin.page>
</div>
