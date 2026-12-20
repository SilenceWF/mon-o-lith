<div wire:poll.visible.{{ live_poll() }}s>
    @include('livewire.assets.partials.subnav', ['current' => 'mine'])
    <h1 class="text-3xl sm:text-4xl">{{ __('assets.nav.mine') }}</h1>

    <section class="mt-5" aria-labelledby="mine-now">
        <h2 id="mine-now" class="eyebrow mb-2">{{ __('assets.mine.now') }} · {{ $open->count() }}</h2>
        <ul class="space-y-2">
            @forelse ($open as $loan)
                <li class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-4 py-3" wire:key="mine-{{ $loan->id }}">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-soft text-brand">{!! icon_svg($loan->asset->category->icon, 'size-6') !!}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-extrabold">{{ $loan->asset->name }}@if ($loan->asset->tag) <span class="font-normal text-ink/70">· {{ $loan->asset->tag }}</span>@endif</p>
                        <p class="text-sm text-ink/75">{{ __('assets.since') }} {{ local_dt($loan->taken_at, 'd/m H:i') }}@if ($loan->expected_return_at) · {{ __('assets.due_back') }} <span @class(['font-bold text-bad' => $loan->isOverdue()])>{{ local_dt($loan->expected_return_at, 'd/m H:i') }}</span>@endif@if ($loan->purpose) · {{ $loan->purpose }}@endif</p>
                    </div>
                    @if ($loan->isOverdue())<span class="rounded-full bg-bad/15 px-3 py-1 text-sm font-extrabold text-bad">{{ __('assets.state.overdue') }}</span>@endif
                    <button type="button" class="btn-primary btn-sm" wire:click="startReturn({{ $loan->id }})">{!! icon_svg('bx-log-out-circle', 'size-4') !!}{{ __('assets.return') }}</button>
                </li>
            @empty
                <li class="glass !rounded-2xl p-6 text-center text-ink/70">{{ __('assets.mine.nothing') }} <a href="{{ route('assets.index') }}" wire:navigate class="font-bold underline">{{ __('assets.mine.browse') }}</a></li>
            @endforelse
        </ul>
    </section>

    @if ($past->isNotEmpty())
        <section class="mt-7" aria-labelledby="mine-past">
            <h2 id="mine-past" class="eyebrow mb-2">{{ __('assets.mine.before') }}</h2>
            <ul class="space-y-2">
                @foreach ($past as $loan)
                    <li class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-4 py-3" wire:key="past-{{ $loan->id }}">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-soft text-muted">{!! icon_svg($loan->asset->category->icon, 'size-5') !!}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-bold">{{ $loan->asset->name }}</p>
                            <p class="text-sm text-ink/70">{{ local_dt($loan->taken_at, 'd/m H:i') }} → {{ local_dt($loan->returned_at, 'd/m H:i') }}@if ($loan->purpose) · {{ $loan->purpose }}@endif</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @include('livewire.assets.partials.return-sheet')
</div>
