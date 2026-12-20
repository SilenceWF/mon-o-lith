<x-admin.page :title="__('admin.screens.title')" :lead="__('admin.screens.lead')">
    <div class="mb-4 flex justify-end">
        <button type="button" class="btn-primary btn-sm" wire:click="create">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('admin.screens.new') }}</button>
    </div>

    <ul class="space-y-2">
        @forelse ($screens as $screen)
            <li wire:key="screen-{{ $screen->id }}" class="glass flex flex-wrap items-center gap-x-4 gap-y-2 !rounded-2xl px-4 py-3" x-data="{ copied: false }">
                <span class="avatar !size-10 !rounded-xl" aria-hidden="true">{!! icon_svg('bx-tv', 'size-5') !!}</span>
                <button type="button" class="min-w-0 flex-1 basis-56 text-start" wire:click="edit({{ $screen->id }})">
                    <span class="block truncate font-extrabold">{{ $screen->name }}</span>
                    <span class="mt-1 flex flex-wrap gap-1">
                        @foreach ($screen->slideKeys() as $slide)<span class="tag">{{ __('screens.slides.'.$slide) }}</span>@endforeach
                        <span class="tag">{{ __('admin.screens.every', ['seconds' => $screen->seconds]) }}</span>
                        @if (! $screen->is_active)<span class="tag !bg-bad/15 !text-bad">{{ __('admin.screens.off') }}</span>@endif
                    </span>
                </button>
                <div class="flex flex-wrap items-center gap-1">
                    <a class="btn-ghost btn-sm" href="{{ $screen->displayUrl() }}" target="_blank" rel="noopener">{!! icon_svg('bx-link-external', 'size-4') !!}{{ __('admin.screens.open') }}</a>
                    <button type="button" class="btn-ghost btn-sm" @click="navigator.clipboard?.writeText(@js($screen->displayUrl())); copied = true; setTimeout(() => copied = false, 1800)">
                        <span x-show="!copied">{{ __('admin.screens.copy') }}</span><span x-show="copied" x-cloak>{{ __('admin.screens.copied') }}</span>
                    </button>
                    <button type="button" class="btn-ghost btn-sm" wire:click="edit({{ $screen->id }})">{{ __('directory.edit') }}</button>
                </div>
            </li>
        @empty
            <li class="card text-center text-ink/70">{{ __('admin.screens.none') }}</li>
        @endforelse
    </ul>

    @if ($editing)
        <x-directory.drawer :title="$editId ? __('admin.screens.edit') : __('admin.screens.new')">
            <form wire:submit="save" id="screen-form" class="space-y-5">
                <div>
                    <label class="label" for="s-name">{{ __('admin.screens.name') }}</label>
                    <input id="s-name" class="field" wire:model="name" autocomplete="off" placeholder="{{ __('admin.screens.name_hint') }}">
                    <x-directory.error for="name" />
                </div>

                <fieldset>
                    <legend class="label">{{ __('admin.screens.slides') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (\App\Models\Screen::SLIDES as $slide)
                            <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-xl border border-line bg-surface/60 px-3 py-2">
                                <input type="checkbox" class="mt-1 size-4" wire:model="slides" value="{{ $slide }}">
                                <span><span class="block font-semibold">{{ __('screens.slides.'.$slide) }}</span><span class="block text-sm text-ink/70">{{ __('admin.screens.slide_hint.'.$slide) }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <x-directory.error for="slides" />
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="s-seconds">{{ __('admin.screens.seconds') }}</label>
                        <input id="s-seconds" type="number" min="{{ \App\Models\Screen::MIN_SECONDS }}" max="{{ \App\Models\Screen::MAX_SECONDS }}" class="field" wire:model="seconds">
                        <x-directory.error for="seconds" />
                    </div>
                    <div>
                        <label class="label" for="s-area">{{ __('admin.screens.area') }}</label>
                        <select id="s-area" class="field" wire:model="areaId">
                            <option value="">{{ __('admin.screens.all_areas') }}</option>
                            @foreach ($areas as $area)<option value="{{ $area->id }}">{{ $area->label() }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="s-locale">{{ __('admin.screens.language') }}</label>
                        <select id="s-locale" class="field" wire:model="locale">
                            <option value="">{{ __('admin.screens.language_default') }}</option>
                            @foreach ($locales as $l)<option value="{{ $l }}">{{ strtoupper($l) }}</option>@endforeach
                        </select>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('admin.screens.titles') }}<span class="block text-sm font-normal text-ink/70">{{ __('admin.screens.titles_hint') }}</span></span><input type="checkbox" class="switch" wire:model="showTitles"></label>
                    <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('admin.screens.active') }}</span><input type="checkbox" class="switch" wire:model="active"></label>
                </div>

                @if ($editId)
                    @php($edited = $screens->firstWhere('id', $editId))
                    @if ($edited)
                        <div class="rounded-2xl border border-line bg-surface/40 p-3" x-data="{ copied: false }">
                            <p class="label">{{ __('admin.screens.link') }}</p>
                            <div class="flex gap-2">
                                <input class="field !text-xs" readonly value="{{ $edited->displayUrl() }}" aria-label="{{ __('admin.screens.link') }}" @focus="$el.select()">
                                <button type="button" class="btn btn-sm" @click="navigator.clipboard?.writeText(@js($edited->displayUrl())); copied = true; setTimeout(() => copied = false, 1800)"><span x-show="!copied">{{ __('admin.screens.copy') }}</span><span x-show="copied" x-cloak>{{ __('admin.screens.copied') }}</span></button>
                            </div>
                            <p class="hint">{{ __('admin.screens.link_hint') }}</p>
                            <button type="button" class="btn-ghost btn-sm mt-2" wire:click="regenerate({{ $edited->id }})" wire:confirm="{{ __('admin.screens.regenerate_confirm') }}">{!! icon_svg('bx-refresh', 'size-4') !!}{{ __('admin.screens.regenerate') }}</button>
                        </div>
                    @endif
                @endif
            </form>
            <x-slot:footer>
                @if ($editId)<button type="button" class="btn-danger btn-sm me-auto" wire:click="delete({{ $editId }})" wire:confirm="{{ __('admin.screens.delete_confirm') }}">{{ __('admin.screens.delete') }}</button>@endif
                <button type="button" class="btn-ghost btn-sm" wire:click="close">{{ __('ui.close') }}</button>
                <button type="submit" form="screen-form" class="btn-primary btn-sm">{{ __('admin.screens.save') }}</button>
            </x-slot:footer>
        </x-directory.drawer>
    @endif
</x-admin.page>
