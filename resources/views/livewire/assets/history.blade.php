<div>
    @include('livewire.assets.partials.subnav', ['current' => 'history'])
    <h1 class="text-3xl sm:text-4xl">{{ __('assets.nav.history') }}</h1>

    <div class="mt-5 flex flex-wrap items-end gap-3">
        <div class="min-w-0 basis-56">
            <label class="label" for="h-item">{{ __('assets.history.item') }}</label>
            <select id="h-item" class="field" wire:model.live="item">
                <option value="">{{ __('assets.history.all_items') }}</option>
                @foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}@if ($i->tag) ({{ $i->tag }})@endif</option>@endforeach
            </select>
        </div>
        <div class="min-w-0 basis-56">
            <label class="label" for="h-person">{{ __('assets.history.person') }}</label>
            <input id="h-person" type="search" class="field" wire:model.live.debounce.300ms="person" autocomplete="off">
        </div>
        <label class="flex min-h-11 items-center gap-2 text-sm font-bold"><input type="checkbox" class="size-5 accent-brand" wire:model.live="out">{{ __('assets.history.out_now') }}</label>
    </div>

    <div class="glass mt-5 !rounded-2xl">
        <div class="overflow-x-auto rounded-2xl">
        <table class="w-full min-w-[44rem] text-sm [&_td]:px-4 [&_td]:py-3 [&_th]:px-4 [&_th]:py-3 [&_th]:text-start [&_th]:text-xs [&_th]:font-extrabold [&_th]:tracking-wide [&_th]:text-muted [&_th]:uppercase [&_tr:not(:last-child)]:border-b [&_tr:not(:last-child)]:border-line/60">
            <thead><tr>
                <th>{{ __('assets.history.item') }}</th><th>{{ __('assets.history.person') }}</th><th>{{ __('assets.history.taken') }}</th><th>{{ __('assets.history.returned') }}</th><th>{{ __('assets.history.details') }}</th>
            </tr></thead>
            <tbody>
                @forelse ($loans as $loan)
                    <tr wire:key="hl-{{ $loan->id }}">
                        <td class="font-bold">{{ $loan->asset->name }}<span class="block text-xs font-normal text-ink/65">{{ $loan->asset->category->label() }}@if ($loan->asset->tag) · {{ $loan->asset->tag }}@endif</span></td>
                        <td>{{ $loan->holder?->name ?? '—' }}@if ($loan->recorded_by && $loan->recorded_by !== $loan->user_id)<span class="block text-xs text-ink/65">{{ __('assets.history.by', ['name' => $loan->recorder?->name ?? '—']) }}</span>@endif</td>
                        <td class="whitespace-nowrap tabular-nums">{{ local_dt($loan->taken_at, 'd/m/Y H:i') }}</td>
                        <td class="whitespace-nowrap tabular-nums">
                            @if ($loan->returned_at){{ local_dt($loan->returned_at, 'd/m/Y H:i') }}@if ($loan->returned_recorded_by && $loan->returned_recorded_by !== $loan->user_id)<span class="block text-xs text-ink/65">{{ __('assets.history.by', ['name' => $loan->returnRecorder?->name ?? '—']) }}</span>@endif
                            @else<span @class(['font-bold', 'text-bad' => $loan->isOverdue()])>{{ $loan->isOverdue() ? __('assets.state.overdue') : __('assets.state.in_use') }}</span>@endif
                        </td>
                        <td class="text-ink/80">
                            @if ($loan->purpose){{ $loan->purpose }}<br>@endif
                            @if ($loan->fuel_out || $loan->fuel_in){{ __('assets.fuel.label') }}: {{ $loan->fuel_out ? __('assets.fuel.'.$loan->fuel_out) : '—' }} → {{ $loan->fuel_in ? __('assets.fuel.'.$loan->fuel_in) : '—' }}<br>@endif
                            @if ($loan->return_note){{ $loan->return_note }}@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-ink/70">{{ __('assets.history.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>
    <div class="mt-3 flex items-center justify-between">
        <button type="button" class="btn btn-sm" wire:click="step(-1)" @disabled($page <= 1)>{{ __('assets.history.newer') }}</button>
        <span class="text-sm text-ink/70">{{ __('assets.history.page', ['page' => $page]) }}</span>
        <button type="button" class="btn btn-sm" wire:click="step(1)" @disabled(! $hasMore)>{{ __('assets.history.older') }}</button>
    </div>
</div>
