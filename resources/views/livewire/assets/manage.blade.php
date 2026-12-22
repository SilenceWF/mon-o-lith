<div>
    @include('livewire.assets.partials.subnav', ['current' => 'manage'])
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl sm:text-4xl">{{ __('assets.nav.manage') }}</h1>
        <button type="button" class="btn-primary" wire:click="{{ $tab === 'items' ? 'newAsset' : 'newCategory' }}">{!! icon_svg('bx-plus', 'size-5') !!}{{ $tab === 'items' ? __('assets.manage.new_item') : __('assets.manage.new_category') }}</button>
    </div>

    <div class="glass mt-5 inline-flex !rounded-xl p-1" role="tablist">
        @foreach (['items', 'categories'] as $t)
            <button type="button" role="tab" wire:click="setTab('{{ $t }}')" aria-selected="{{ $tab === $t ? 'true' : 'false' }}"
                @class(['min-h-9 rounded-lg px-4 text-sm font-bold', 'bg-brand text-on-brand' => $tab === $t, 'text-ink/75 hover:bg-soft/70' => $tab !== $t])>{{ __('assets.manage.tab_'.$t) }}</button>
        @endforeach
    </div>

    @if ($tab === 'items')
        <ul class="mt-5 space-y-2">
            @forelse ($assets as $a)
                <li class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-4 py-3" wire:key="ma-{{ $a->id }}">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-soft text-brand">{!! icon_svg($a->category->icon, 'size-6') !!}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-extrabold">{{ $a->name }}@if ($a->tag) <span class="font-normal text-ink/70">· {{ $a->tag }}</span>@endif</p>
                        <p class="text-sm text-ink/75">{{ $a->category->label() }}@if ($a->department) · {{ $a->department->label() }}@endif</p>
                    </div>
                    @unless ($a->is_active)<span class="tag">{{ __('assets.manage.retired') }}</span>@endunless
                    @if ($a->isOutOfService())<span class="rounded-full bg-warn/15 px-3 py-1 text-sm font-extrabold text-warn">{{ __('assets.state.out') }}</span>@endif
                    @if ($a->openLoan)<span class="tag">{{ __('assets.manage.with', ['name' => $a->openLoan->holder?->name ?? '—']) }}</span>@endif
                    <button type="button" class="btn btn-sm" wire:click="editAsset({{ $a->id }})">{!! icon_svg('bx-pencil', 'size-4') !!}{{ __('assets.manage.edit') }}<span class="sr-only"> {{ $a->name }}</span></button>
                </li>
            @empty
                <li class="glass !rounded-2xl p-6 text-center text-ink/70">{{ __('assets.manage.no_items') }}</li>
            @endforelse
        </ul>
    @else
        <ul class="mt-5 space-y-2">
            @forelse ($categories as $c)
                <li class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-4 py-3" wire:key="mc-{{ $c->id }}">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-soft text-brand">{!! icon_svg($c->icon, 'size-6') !!}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-extrabold">{{ $c->label() }}</p>
                        <p class="text-sm text-ink/75">{{ __('assets.manage.kind_'.$c->kind) }} · {{ trans_choice('assets.manage.items_count', $c->assets_count, ['count' => $c->assets_count]) }}</p>
                    </div>
                    <button type="button" class="btn btn-sm" wire:click="editCategory({{ $c->id }})">{!! icon_svg('bx-pencil', 'size-4') !!}{{ __('assets.manage.edit') }}<span class="sr-only"> {{ $c->label() }}</span></button>
                </li>
            @empty
                <li class="glass !rounded-2xl p-6 text-center text-ink/70">{{ __('assets.manage.no_categories') }}</li>
            @endforelse
        </ul>
    @endif

    {{-- Item form --}}
    @if ($assetForm)
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="af-title" @keydown.escape.window="$wire.closeAsset()">
            <div class="absolute inset-0 bg-black/35" wire:click="closeAsset"></div>
            <form wire:submit="saveAsset" class="glass-strong sheet-in relative max-h-[92dvh] w-full max-w-lg !rounded-3xl flex flex-col" x-data x-trap.noscroll="true">
                <div class="min-h-0 space-y-4 overflow-y-auto p-6 rounded-3xl">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="af-title" class="text-2xl">{{ $assetId ? __('assets.manage.edit_item') : __('assets.manage.new_item') }}</h2>
                    <button type="button" class="icon-btn shrink-0" wire:click="closeAsset" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
                </div>
                <div>
                    <label class="label" for="a-name">{{ __('assets.manage.name') }}</label>
                    <input id="a-name" class="field" wire:model="aName" maxlength="120" autocomplete="off" required>
                    @error('aName')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="a-tag">{{ __('assets.manage.tag') }}</label>
                        <input id="a-tag" class="field" wire:model="aTag" maxlength="40" autocomplete="off" placeholder="{{ __('assets.manage.tag_hint') }}">
                        @error('aTag')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="a-cat">{{ __('assets.manage.category') }}</label>
                        <select id="a-cat" class="field" wire:model="aCategory" required>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->label() }}</option>@endforeach</select>
                        @error('aCategory')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="label" for="a-dep">{{ __('assets.manage.department') }}</label>
                    <select id="a-dep" class="field" wire:model="aDepartment"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach</select>
                    <span class="hint">{{ __('assets.manage.department_hint') }}</span>
                </div>
                <div>
                    <label class="label" for="a-notes">{{ __('assets.manage.notes') }}</label>
                    <textarea id="a-notes" class="field !min-h-20 py-2" wire:model="aNotes" maxlength="2000"></textarea>
                </div>
                <div class="space-y-2 rounded-2xl bg-soft/60 p-3">
                    <label class="flex min-h-9 items-center gap-2 text-sm font-bold"><input type="checkbox" class="size-5 accent-brand" wire:model.live="aOut">{{ __('assets.manage.out_of_service') }}</label>
                    @if ($aOut)
                        <label class="label" for="a-outnote">{{ __('assets.manage.out_note') }}</label>
                        <input id="a-outnote" class="field" wire:model="aOutNote" maxlength="200" autocomplete="off">
                    @endif
                    @if ($assetId)
                        <label class="flex min-h-9 items-center gap-2 text-sm font-bold"><input type="checkbox" class="size-5 accent-brand" wire:model="aActive">{{ __('assets.manage.active') }}</label>
                        <span class="hint !mt-0">{{ __('assets.manage.active_hint') }}</span>
                        @error('aActive')<p class="text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                    @endif
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn" wire:click="closeAsset">{{ __('assets.cancel') }}</button>
                    <button class="btn-primary">{!! icon_svg('bx-check', 'size-5') !!}{{ __('assets.manage.save') }}</button>
                </div>
                </div>
            </form>
        </div>
    @endif

    {{-- Category form --}}
    @if ($categoryForm)
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="cf-title" @keydown.escape.window="$wire.closeCategory()">
            <div class="absolute inset-0 bg-black/35" wire:click="closeCategory"></div>
            <form wire:submit="saveCategory" class="glass-strong sheet-in relative max-h-[92dvh] w-full max-w-lg !rounded-3xl flex flex-col" x-data x-trap.noscroll="true">
                <div class="min-h-0 space-y-4 overflow-y-auto p-6 rounded-3xl">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="cf-title" class="text-2xl">{{ $categoryId ? __('assets.manage.edit_category') : __('assets.manage.new_category') }}</h2>
                    <button type="button" class="icon-btn shrink-0" wire:click="closeCategory" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
                </div>
                @unless ($categoryId)
                    <div>
                        <label class="label" for="c-key">{{ __('assets.manage.key') }}</label>
                        <input id="c-key" class="field" wire:model="cKey" maxlength="60" autocomplete="off" required placeholder="laptops">
                        <span class="hint">{{ __('assets.manage.key_hint') }}</span>
                        @error('cKey')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endunless
                @foreach ($locales as $loc)
                    <div>
                        <label class="label" for="c-name-{{ $loc }}">{{ __('assets.manage.name') }} ({{ strtoupper($loc) }})</label>
                        <input id="c-name-{{ $loc }}" class="field" wire:model="cName.{{ $loc }}" maxlength="80" autocomplete="off" @if ($loop->first) required @endif>
                        @error('cName.'.$loc)<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="c-icon">{{ __('assets.manage.icon') }} <span class="text-brand">{!! icon_svg($cIcon, 'inline size-5') !!}</span></label>
                        <input id="c-icon" class="field" wire:model.live.debounce.300ms="cIcon" maxlength="60" autocomplete="off" placeholder="bx-laptop">
                        <span class="hint">{{ __('assets.manage.icon_hint') }}</span>
                        @error('cIcon')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="c-kind">{{ __('assets.manage.kind') }}</label>
                        <select id="c-kind" class="field" wire:model="cKind">@foreach (\App\Models\AssetCategory::KINDS as $k)<option value="{{ $k }}">{{ __('assets.manage.kind_'.$k) }}</option>@endforeach</select>
                        <span class="hint">{{ __('assets.manage.kind_hint') }}</span>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn" wire:click="closeCategory">{{ __('assets.cancel') }}</button>
                    <button class="btn-primary">{!! icon_svg('bx-check', 'size-5') !!}{{ __('assets.manage.save') }}</button>
                </div>
                </div>
            </form>
        </div>
    @endif
</div>
