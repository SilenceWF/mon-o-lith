{{-- Mini calendar and the legend of booking types. --}}
<aside class="space-y-4 xl:sticky xl:top-24 xl:self-start">
    @isset($mini)
        <div class="glass !rounded-2xl p-3" aria-label="{{ __('rooms.calendar.mini') }}">
            <div class="mb-2 flex items-center justify-between">
                <button type="button" class="icon-btn !size-8" wire:click="miniStep(-1)" aria-label="{{ __('rooms.calendar.prev') }}">{!! icon_svg('bx-chevron-left', 'size-4') !!}</button>
                <span class="text-sm font-extrabold first-letter:uppercase">{{ $mini['label'] }}</span>
                <button type="button" class="icon-btn !size-8" wire:click="miniStep(1)" aria-label="{{ __('rooms.calendar.next') }}">{!! icon_svg('bx-chevron-right', 'size-4') !!}</button>
            </div>
            <div class="grid grid-cols-7 text-center text-[11px] font-bold uppercase text-ink/60">@foreach ($mini['weekdays'] as $wd)<span class="py-1">{{ $wd }}</span>@endforeach</div>
            @foreach ($mini['weeks'] as $week)
                <div class="grid grid-cols-7">
                    @foreach ($week as $cell)
                        <button type="button" wire:click="goto('{{ $cell['date'] }}')" wire:key="mini-{{ $cell['date'] }}"
                            @class(['m-px flex aspect-square items-center justify-center rounded-lg text-sm font-semibold', 'text-muted font-medium' => $cell['out'], 'hover:bg-soft/80' => ! $cell['selected'], 'bg-brand text-on-brand' => $cell['selected'], 'ring-2 ring-brand/70' => $cell['today'] && ! $cell['selected']])
                            @if ($cell['selected']) aria-current="date" @endif>{{ $cell['day'] }}</button>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endisset

    @if ($types->isNotEmpty())
        <div class="glass !rounded-2xl p-4">
            <h2 class="eyebrow mb-2 !text-ink/70">{{ __('rooms.calendar.legend') }}</h2>
            <ul class="space-y-1.5 text-sm font-semibold">
                @foreach ($types as $type)
                    <li class="flex items-center gap-2"><span class="size-4 rounded" style="background: {{ $type->color }}"></span>{{ $type->label() }}</li>
                @endforeach
                <li class="flex items-center gap-2"><span class="size-4 rounded border-2 border-dashed border-ink/60"></span>{{ __('rooms.status.tentative') }}</li>
                <li class="flex items-center gap-2">{!! icon_svg('bx-repeat', 'size-4') !!}{{ __('rooms.sheet.repeating') }}</li>
            </ul>
        </div>
    @endif
</aside>
