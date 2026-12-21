<div>
    <h1 class="text-3xl sm:text-4xl">{{ __('presence.title') }}</h1>
    <p class="mt-1 max-w-3xl text-ink/80">{{ __('presence.lead') }}</p>

    <section class="glass mt-5 !rounded-2xl p-4 sm:p-5" aria-labelledby="pr-promise">
        <h2 id="pr-promise" class="flex items-center gap-2 font-extrabold">{!! icon_svg('bx-lock-alt', 'size-5') !!}{{ __('presence.promise.title') }}</h2>
        <ul class="mt-2 list-disc space-y-1 ps-5 text-sm text-ink/80">
            @foreach (['only_you', 'nothing_detected', 'who_sees', 'gone'] as $line)<li>{{ __('presence.promise.'.$line) }}</li>@endforeach
        </ul>
    </section>

    <h2 class="eyebrow mb-2 mt-7">{{ __('presence.days') }}</h2>
    <ul class="space-y-2">
        @foreach ($days as $d)
            <li wire:key="d-{{ $d['day'] }}" @class(['glass flex flex-wrap items-center justify-between gap-x-4 gap-y-2 !rounded-2xl px-4 py-2.5', 'opacity-75' => $d['weekend'] && ! $d['status']])>
                <p class="min-w-0 basis-72 capitalize"><span class="font-extrabold">{{ $d['label'] }}</span>@if ($d['today']) <span class="tag ms-1 normal-case">{{ __('presence.today') }}</span>@endif</p>
                <div class="flex flex-wrap gap-2" role="group" aria-label="{{ $d['label'] }}">
                    @foreach ($statuses as $s)
                        <button type="button" wire:click="choose('{{ $d['day'] }}', '{{ $s }}')" aria-pressed="{{ $d['status'] === $s ? 'true' : 'false' }}" @class(['btn btn-sm', '!border-brand !bg-brand !text-on-brand' => $d['status'] === $s])>{!! icon_svg(['office' => 'bx-buildings', 'remote' => 'bx-home', 'away' => 'bx-trip'][$s], 'size-4') !!}{{ __('presence.statuses.'.$s) }}</button>
                    @endforeach
                </div>
            </li>
        @endforeach
    </ul>

    @if ($any)
        <div class="mt-6"><button type="button" class="btn" wire:click="clearAll" wire:confirm="{{ __('presence.clear_confirm') }}">{{ __('presence.clear') }}</button></div>
    @endif
</div>
