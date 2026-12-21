<div wire:poll.visible.20s>
    @include('livewire.visitors.subnav', ['current' => 'desk', 'desk' => true])
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl sm:text-4xl">{{ __('visitors.desk.title') }}</h1>
            <p class="mt-1 text-lg font-semibold capitalize text-ink/75">{{ $dayLabel }}@if ($isToday) · {{ __('visitors.desk.today') }}@endif</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex items-center gap-1">
                <button type="button" class="icon-btn" wire:click="go('prev')" aria-label="{{ __('visitors.desk.prev') }}">{!! icon_svg('bx-chevron-left', 'size-5') !!}</button>
                <button type="button" class="btn-ghost btn-sm" wire:click="go('today')" @disabled($isToday)>{{ __('visitors.desk.today') }}</button>
                <button type="button" class="icon-btn" wire:click="go('next')" aria-label="{{ __('visitors.desk.next') }}">{!! icon_svg('bx-chevron-right', 'size-5') !!}</button>
            </div>
            <a class="btn" href="{{ route('visitors.badges', ['day' => $day]) }}" target="_blank" rel="noopener">{!! icon_svg('bx-printer', 'size-5') !!}{{ __('visitors.badges.all') }}</a>
            <button type="button" class="btn-primary" wire:click="openSheet">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('visitors.desk.add') }}</button>
        </div>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3">
        <div class="relative min-w-0 flex-1 basis-64">
            <label class="sr-only" for="v-find">{{ __('visitors.desk.find') }}</label>
            <input id="v-find" type="search" class="field" wire:model.live.debounce.300ms="find" placeholder="{{ __('visitors.desk.find') }}" autocomplete="off" x-init="if (matchMedia('(pointer: fine)').matches) $el.focus()">
        </div>
        <p class="flex gap-2 text-sm font-bold"><span class="tag">{{ __('visitors.desk.count_expected', ['count' => $expected->count()]) }}</span><span class="tag !bg-ok/15 !text-ok">{{ __('visitors.desk.count_onsite', ['count' => $onSite->count()]) }}</span></p>
    </div>

    <div class="mt-6 space-y-7">
        @foreach ([['expected', $expected], ['onsite', $onSite], ['gone', $gone]] as [$key, $list])
            @if ($list->isNotEmpty())
                <section aria-labelledby="dg-{{ $key }}">
                    <h2 id="dg-{{ $key }}" class="eyebrow mb-2">{{ __('visitors.desk.groups.'.$key) }} · {{ $list->count() }}</h2>
                    <ul class="space-y-2">
                        @foreach ($list as $v)
                            @include('livewire.visitors.row', ['v' => $v, 'showHost' => true, 'actions' => 'desk', 'highlight' => $highlight, 'briefing' => $briefing])
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach

        @if ($expected->isEmpty() && $onSite->isEmpty() && $gone->isEmpty())
            <div class="glass !rounded-2xl p-8 text-center">
                <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-soft text-brand">{!! icon_svg('bx-id-card', 'size-8') !!}</span>
                <p class="mt-3 text-lg font-extrabold">{{ __('visitors.desk.empty') }}</p>
            </div>
        @endif
    </div>

    @if ($sheet)
        @include('livewire.visitors.sheet', ['desk' => true, 'hosts' => $hosts, 'invite' => $invite])
    @endif
</div>
