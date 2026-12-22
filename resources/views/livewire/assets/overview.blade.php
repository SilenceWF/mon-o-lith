<div data-live wire:poll.visible.{{ live_poll() }}s>
    @include('livewire.assets.partials.subnav', ['current' => 'overview'])
    <h1 class="text-3xl sm:text-4xl">{{ __('assets.title') }}</h1>
    <p class="mt-1 text-ink/75">{{ __('assets.intro') }}</p>
    @if ($scanNote)
        <div class="glass-tint mt-4 flex items-start gap-3 !rounded-2xl p-4" role="status">{!! icon_svg('bx-qr-scan', 'mt-0.5 size-6 shrink-0 text-brand') !!}<p class="font-bold">{{ $scanNote }}</p></div>
    @endif

    @if ($summary->isEmpty())
        <div class="glass mt-6 !rounded-2xl p-8 text-center">
            <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-soft text-brand">{!! icon_svg('bx-laptop', 'size-8') !!}</span>
            <p class="mt-3 text-lg font-extrabold">{{ __('assets.empty') }}</p>
            <p class="text-ink/70">{{ $equipment->canManage($me) ? __('assets.empty_manage') : __('assets.empty_hint') }}</p>
        </div>
    @else
        {{-- How many are free, per kind. Pressing one filters the list below. --}}
        <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="group" aria-label="{{ __('assets.summary') }}">
            @foreach ($summary as $s)
                @php($pct = $s['total'] ? round($s['free'] / $s['total'] * 100) : 0)
                <button type="button" wire:click="pick('{{ $s['category']->key }}')" aria-pressed="{{ $category === $s['category']->key ? 'true' : 'false' }}" wire:key="sum-{{ $s['category']->id }}"
                    @class(['glass !rounded-2xl p-4 text-start transition hover:-translate-y-0.5', '!border-brand ring-2 ring-brand' => $category === $s['category']->key])>
                    <span class="flex items-center gap-3">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-soft text-brand">{!! icon_svg($s['category']->icon, 'size-6') !!}</span>
                        <span class="min-w-0">
                            <span class="block truncate font-extrabold">{{ $s['category']->label() }}</span>
                            <span class="block text-2xl font-extrabold leading-tight tabular-nums">{{ $s['free'] }}<span class="text-base font-bold text-ink/65"> / {{ $s['total'] }}</span></span>
                        </span>
                    </span>
                    <span class="mt-2 block text-sm text-ink/75">{{ __('assets.free_of', ['free' => $s['free'], 'total' => $s['total']]) }}@if ($s['out']) · {{ __('assets.out_count', ['count' => $s['out']]) }}@endif</span>
                    <span class="mt-2 block h-2 overflow-hidden rounded-full bg-soft" aria-hidden="true"><span class="block h-2 rounded-full bg-ok" style="width: {{ $pct }}%"></span></span>
                </button>
            @endforeach
        </div>

        <div class="mt-5 flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1 basis-56">
                <label class="label" for="as-q">{{ __('assets.search') }}</label>
                <input id="as-q" type="search" class="field" wire:model.live.debounce.250ms="q" autocomplete="off" placeholder="{{ __('assets.search_hint') }}">
            </div>
            <label class="flex min-h-11 items-center gap-2 text-sm font-bold"><input type="checkbox" class="size-5 accent-brand" wire:model.live="free">{{ __('assets.only_free') }}</label>
            @if ($category !== '' || $free || trim($q) !== '')<button type="button" class="btn btn-sm" wire:click="$set('category', ''); $set('free', false); $set('q', '')">{{ __('assets.clear_filters') }}</button>@endif
        </div>

        <ul class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($shown as $asset)
                @php($loan = $asset->openLoan)
                <li class="glass flex flex-col !rounded-2xl p-4" wire:key="asset-{{ $asset->id }}">
                    <div class="flex items-start gap-3">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-soft text-brand">{!! icon_svg($asset->category->icon, 'size-6') !!}</span>
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-lg font-extrabold">{{ $asset->name }}</h2>
                            <p class="truncate text-sm text-ink/70">{{ $asset->category->label() }}@if ($asset->tag) · <span class="tabular-nums">{{ $asset->tag }}</span>@endif</p>
                        </div>
                        @if ($asset->state === 'available')
                            <span class="shrink-0 rounded-full bg-ok/15 px-3 py-1 text-sm font-extrabold text-ok">{{ __('assets.state.available') }}</span>
                        @elseif ($asset->state === 'out')
                            <span class="shrink-0 rounded-full bg-warn/15 px-3 py-1 text-sm font-extrabold text-warn">{{ __('assets.state.out') }}</span>
                        @elseif ($loan->isOverdue())
                            <span class="shrink-0 rounded-full bg-bad/15 px-3 py-1 text-sm font-extrabold text-bad">{{ __('assets.state.overdue') }}</span>
                        @else
                            <span class="shrink-0 rounded-full bg-soft px-3 py-1 text-sm font-extrabold">{{ __('assets.state.in_use') }}</span>
                        @endif
                    </div>

                    @if ($loan)
                        <dl class="mt-3 space-y-1 text-sm">
                            <div class="flex gap-2"><dt class="font-bold">{{ __('assets.with') }}</dt><dd>{{ $loan->holder?->name ?? '—' }}@if ($loan->user_id === $me->id) <span class="tag">{{ __('assets.you') }}</span>@endif</dd></div>
                            <div class="flex gap-2"><dt class="font-bold">{{ __('assets.since') }}</dt><dd>{{ local_dt($loan->taken_at, 'd/m H:i') }}</dd></div>
                            @if ($loan->expected_return_at)<div class="flex gap-2"><dt class="font-bold">{{ __('assets.due_back') }}</dt><dd @class(['font-bold text-bad' => $loan->isOverdue()])>{{ local_dt($loan->expected_return_at, 'd/m H:i') }}</dd></div>@endif
                            @if ($loan->purpose)<div class="flex gap-2"><dt class="font-bold">{{ $asset->isVehicle() ? __('assets.destination') : __('assets.purpose_short') }}</dt><dd class="min-w-0 break-words">{{ $loan->purpose }}</dd></div>@endif
                        </dl>
                    @elseif ($asset->state === 'out' && $asset->out_of_service_note)
                        <p class="mt-3 text-sm text-ink/75">{{ $asset->out_of_service_note }}</p>
                    @endif

                    <div class="mt-auto flex flex-wrap gap-2 pt-4">
                        @if ($asset->state === 'available' && $equipment->canTake($me, $asset))
                            <button type="button" class="btn-primary btn-sm" wire:click="startTake({{ $asset->id }})">{!! icon_svg('bx-log-in-circle', 'size-4') !!}{{ __('assets.take') }}</button>
                        @endif
                        @if ($loan && $equipment->canReturn($me, $loan))
                            <button type="button" class="btn-primary btn-sm" wire:click="startReturn({{ $loan->id }})">{!! icon_svg('bx-log-out-circle', 'size-4') !!}{{ $loan->user_id === $me->id ? __('assets.return') : __('assets.record_return') }}</button>
                        @endif
                    </div>
                </li>
            @empty
                <li class="glass !rounded-2xl p-6 text-center text-ink/70 md:col-span-2 xl:col-span-3">{{ __('assets.none_match') }}</li>
            @endforelse
        </ul>
    @endif

    {{-- Take sheet --}}
    @if ($take)
        @php($vehicle = $take->isVehicle())
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="take-title" @keydown.escape.window="$wire.closeTake()">
            <div class="absolute inset-0 bg-black/35" wire:click="closeTake"></div>
            <form wire:submit="confirmTake" class="glass-strong sheet-in relative max-h-[92dvh] w-full max-w-md !rounded-3xl flex flex-col" x-data x-trap.noscroll="true">
                <div class="min-h-0 space-y-4 overflow-y-auto p-6 rounded-3xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="eyebrow !text-ink/70">{{ __('assets.take_title') }}</p>
                        <h2 id="take-title" class="mt-0.5 text-2xl">{{ $take->name }}</h2>
                    </div>
                    <button type="button" class="icon-btn shrink-0" wire:click="closeTake" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
                </div>
                @if ($people->isNotEmpty())
                    <div>
                        <label class="label" for="take-for">{{ __('assets.taken_by') }}</label>
                        <select id="take-for" class="field" wire:model="holderId">
                            <option value="">{{ __('assets.me') }}</option>
                            @foreach ($people as $person)@continue($person->id === $me->id)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach
                        </select>
                        <span class="hint">{{ __('assets.taken_by_hint') }}</span>
                    </div>
                @endif
                <div>
                    <label class="label" for="take-purpose">{{ $vehicle ? __('assets.destination') : __('assets.purpose') }}</label>
                    <input id="take-purpose" class="field" wire:model="purpose" maxlength="160" autocomplete="off" @if ($vehicle) required @endif placeholder="{{ $vehicle ? __('assets.destination_hint') : __('assets.purpose_hint') }}">
                </div>
                <fieldset>
                    <legend class="label">{{ __('assets.expected_back') }}@unless ($vehicle) <span class="font-normal text-ink/65">({{ __('assets.optional') }})</span>@endunless</legend>
                    <div class="grid grid-cols-2 gap-3">
                        <input type="date" class="field" wire:model="returnDate" min="{{ $now->format('Y-m-d') }}" aria-label="{{ __('assets.return_date') }}">
                        <input type="time" class="field" wire:model="returnTime" aria-label="{{ __('assets.return_time') }}">
                    </div>
                </fieldset>
                @if ($vehicle)
                    <div>
                        <label class="label" for="take-fuel">{{ __('assets.fuel.now') }}</label>
                        <select id="take-fuel" class="field" wire:model="fuel" required>
                            <option value="">{{ __('assets.fuel.choose') }}</option>
                            @foreach (\App\Models\AssetLoan::FUEL as $f)<option value="{{ $f }}">{{ __('assets.fuel.'.$f) }}</option>@endforeach
                        </select>
                    </div>
                @endif
                @foreach ($problems as $problem)<p class="text-sm font-semibold text-bad" role="alert">{{ $problem }}</p>@endforeach
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn" wire:click="closeTake">{{ __('assets.cancel') }}</button>
                    <button class="btn-primary">{!! icon_svg('bx-check', 'size-5') !!}{{ __('assets.take_confirm') }}</button>
                </div>
                </div>
            </form>
        </div>
    @endif

    @include('livewire.assets.partials.return-sheet')
</div>
