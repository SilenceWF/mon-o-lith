<div>
    @include('livewire.assets.partials.subnav', ['current' => 'deadlines'])
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl sm:text-4xl">{{ __('assets.deadlines.title') }}</h1>
            <p class="mt-1 max-w-2xl text-ink/75">{{ __('assets.deadlines.lead') }}</p>
        </div>
        <button type="button" class="btn-primary" wire:click="openSheet">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('assets.deadlines.add') }}</button>
    </div>

    <div class="mt-5 flex flex-wrap gap-2" role="group" aria-label="{{ __('assets.deadlines.filter') }}">
        @foreach (['all', 'soon', 'overdue'] as $f)
            <button type="button" wire:click="filter('{{ $f }}')" aria-pressed="{{ $show === $f ? 'true' : 'false' }}" @class(['chip', '!border-brand !bg-brand !text-on-brand' => $show === $f])>{{ __('assets.deadlines.filters.'.$f) }} · {{ $counts[$f] }}</button>
        @endforeach
    </div>

    <ul class="mt-5 space-y-2">
        @forelse ($list as $d)
            @php($left = $d->daysLeft($today))
            @php($state = $d->state($today))
            <li wire:key="dl-{{ $d->id }}" class="glass flex flex-wrap items-center gap-x-4 gap-y-2 !rounded-2xl px-4 py-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-soft text-brand">{!! icon_svg($d->asset->category->icon, 'size-6') !!}</span>
                <div class="min-w-0 flex-1 basis-60">
                    <p class="truncate font-extrabold">{{ $d->asset->name }}@if ($d->asset->tag) <span class="font-normal text-ink/70">· {{ $d->asset->tag }}</span>@endif</p>
                    <p class="text-sm font-semibold text-ink/80">{{ $d->label() }} · {{ $d->due_on->format('d/m/Y') }}</p>
                    @if ($d->notes)<p class="truncate text-sm text-ink/70">{{ $d->notes }}</p>@endif
                </div>
                <span @class(['rounded-full px-3 py-1 text-sm font-extrabold', 'bg-bad/15 text-bad' => $state === 'overdue', 'bg-warn/15 text-warn' => $state === 'soon', 'bg-ok/15 text-ok' => $state === 'ok'])>
                    @if ($left < 0){{ trans_choice('assets.deadlines.overdue_by', abs($left), ['count' => abs($left)]) }}
                    @elseif ($left === 0){{ __('assets.deadlines.notify.today') }}
                    @else{{ trans_choice('assets.deadlines.in_days', $left, ['count' => $left]) }}@endif
                </span>
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button" class="btn-primary btn-sm" wire:click="openRenew({{ $d->id }})">{!! icon_svg('bx-refresh', 'size-4') !!}{{ __('assets.deadlines.renewed_button') }}</button>
                    <button type="button" class="btn-ghost btn-sm" wire:click="openSheet({{ $d->id }})">{{ __('assets.manage.edit') }}<span class="sr-only"> {{ $d->asset->name }} {{ $d->label() }}</span></button>
                </div>
            </li>
        @empty
            <li class="glass !rounded-2xl p-8 text-center">
                <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-soft text-brand">{!! icon_svg('bx-calendar-check', 'size-8') !!}</span>
                <p class="mt-3 text-lg font-extrabold">{{ __($show === 'all' ? 'assets.deadlines.empty' : 'assets.deadlines.empty_filtered') }}</p>
                @if ($show === 'all')<p class="text-ink/70">{{ __('assets.deadlines.empty_hint') }}</p>@endif
            </li>
        @endforelse
    </ul>

    {{-- Renewed: the new date --}}
    @if ($renewId && $renewing)
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="rn-title" @keydown.escape.window="$wire.closeSheet()">
            <div class="absolute inset-0 bg-black/35" wire:click="closeSheet"></div>
            <form wire:submit="renew" class="glass-strong sheet-in relative w-full max-w-md space-y-4 !rounded-3xl p-6" x-data x-trap.noscroll="true">
                <h2 id="rn-title" class="text-2xl">{{ __('assets.deadlines.renew_title', ['what' => $renewing->label(), 'asset' => $renewing->asset->name]) }}</h2>
                <div>
                    <label class="label" for="rn-date">{{ __('assets.deadlines.renew_until') }}</label>
                    <input id="rn-date" type="date" class="field" wire:model="renewDate" required>
                    <x-directory.error for="renewDate" />
                    <span class="hint">{{ __('assets.deadlines.renew_hint') }}</span>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-ghost" wire:click="closeSheet">{{ __('ui.close') }}</button>
                    <button type="submit" class="btn-primary">{{ __('assets.deadlines.renew_save') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($sheet)
        <x-directory.drawer :title="$editId ? __('assets.deadlines.edit') : __('assets.deadlines.add')" close="closeSheet">
            <form wire:submit="save" id="deadline-form" class="space-y-4" x-data="{ kind: @entangle('kind') }">
                <div>
                    <label class="label" for="d-asset">{{ __('assets.deadlines.fields.asset') }}</label>
                    <select id="d-asset" class="field" wire:model="assetId">
                        @foreach ($assets as $a)<option value="{{ $a->id }}">{{ $a->name }}@if ($a->tag) · {{ $a->tag }}@endif</option>@endforeach
                    </select>
                    <x-directory.error for="assetId" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="d-kind">{{ __('assets.deadlines.fields.kind') }}</label>
                        <select id="d-kind" class="field" wire:model="kind" x-model="kind">
                            @foreach (\App\Models\AssetDeadline::KINDS as $k)<option value="{{ $k }}">{{ __('assets.deadlines.kinds.'.$k) }}</option>@endforeach
                        </select>
                        <x-directory.error for="kind" />
                    </div>
                    <div>
                        <label class="label" for="d-due">{{ __('assets.deadlines.fields.due') }}</label>
                        <input id="d-due" type="date" class="field" wire:model="due" required>
                        <x-directory.error for="due" />
                    </div>
                </div>
                <div x-show="kind === 'other'" x-cloak>
                    <label class="label" for="d-title">{{ __('assets.deadlines.fields.title') }}</label>
                    <input id="d-title" class="field" wire:model="title" maxlength="120" autocomplete="off" placeholder="{{ __('assets.deadlines.fields.title_hint') }}">
                    <x-directory.error for="title" />
                </div>
                <div>
                    <label class="label" for="d-notes">{{ __('assets.deadlines.fields.notes') }}</label>
                    <input id="d-notes" class="field" wire:model="notes" maxlength="300" autocomplete="off" placeholder="{{ __('assets.deadlines.fields.notes_hint') }}">
                </div>
                <p class="text-sm text-ink/70">{{ __('assets.deadlines.who') }}</p>
            </form>
            <x-slot:footer>
                @if ($editId)<button type="button" class="btn-danger btn-sm me-auto" wire:click="remove({{ $editId }})" wire:confirm="{{ __('assets.deadlines.remove_confirm') }}">{{ __('assets.deadlines.remove') }}</button>@endif
                <button type="button" class="btn-ghost btn-sm" wire:click="closeSheet">{{ __('ui.close') }}</button>
                <button type="submit" form="deadline-form" class="btn-primary btn-sm">{{ __('visitors.save') }}</button>
            </x-slot:footer>
        </x-directory.drawer>
    @endif
</div>
