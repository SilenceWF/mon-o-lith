<div wire:poll.visible.30s>
    @include('livewire.visitors.subnav', ['current' => 'index', 'desk' => $desk])
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl sm:text-4xl">{{ __('visitors.title') }}</h1>
            <p class="mt-1 max-w-2xl text-ink/75">{{ __('visitors.lead') }}</p>
        </div>
        <button type="button" class="btn-primary" wire:click="openSheet">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('visitors.expect') }}</button>
    </div>

    <div class="mt-6 space-y-7">
        @foreach ([['today', $today], ['upcoming', $upcoming], ['earlier', $earlier]] as [$key, $list])
            @if ($list->isNotEmpty())
                <section aria-labelledby="vg-{{ $key }}">
                    <h2 id="vg-{{ $key }}" class="eyebrow mb-2">{{ __('visitors.groups.'.$key) }} · {{ $list->count() }}</h2>
                    <ul class="space-y-2">
                        @foreach ($list as $v)
                            @include('livewire.visitors.row', ['v' => $v, 'showHost' => false, 'actions' => 'host'])
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach

        @if ($today->isEmpty() && $upcoming->isEmpty() && $earlier->isEmpty())
            <div class="glass !rounded-2xl p-8 text-center">
                <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-soft text-brand">{!! icon_svg('bx-id-card', 'size-8') !!}</span>
                <p class="mt-3 text-lg font-extrabold">{{ __('visitors.empty') }}</p>
                <p class="text-ink/70">{{ __('visitors.empty_hint') }}</p>
            </div>
        @endif
    </div>

    @if ($sheet)
        @include('livewire.visitors.sheet', ['desk' => $desk, 'hosts' => $hosts, 'invite' => $invite])
    @endif
</div>
