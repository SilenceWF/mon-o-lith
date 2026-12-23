<x-admin.page :title="__('directory.apps.title')" :lead="__('directory.apps.lead')">
    <div class="mb-4 flex justify-end">
        <button type="button" class="btn-primary btn-sm" wire:click="create">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('directory.apps.new') }}</button>
    </div>

    <ul class="space-y-2" wire:sort="reorder">
        @forelse ($apps as $app)
            @php($color = $app->color ?: setting('branding.colors.light.primary', '#F08A24'))
            <li wire:key="app-{{ $app->id }}" wire:sort:item="{{ $app->id }}" @class(['glass flex flex-wrap items-center gap-x-4 gap-y-2 !rounded-2xl px-4 py-3', 'border border-dashed border-ink/30' => ! $app->is_enabled])>
                <span wire:sort:handle class="cursor-grab text-muted" title="{{ __('directory.drag') }}">{!! icon_svg('bx-dots-vertical-rounded', 'size-5') !!}</span>
                <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl" style="background: {{ $color }}; color: {{ contrast_color($color) }}">{!! icon_svg($app->icon, 'size-5') !!}</span>
                <button type="button" class="min-w-0 flex-1 basis-48 text-start" wire:click="edit({{ $app->id }})">
                    <span class="block truncate font-extrabold">{{ $app->label() }}</span>
                    <span class="block truncate text-sm text-ink/70">{{ $app->kind === 'link' ? $app->url : $app->blurb() }}</span>
                </button>
                <div class="flex flex-wrap gap-1.5">
                    <span class="tag">{{ __('directory.apps.kinds.'.$app->kind) }}</span>
                    <span class="tag">{{ __('directory.apps.visibility_'.$app->visibility) }}@if ($app->visibility === 'permission') · {{ \App\Auth\Permissions::label((string) $app->permission) }}@endif</span>
                </div>
                <div class="flex items-center gap-1" wire:sort:ignore>
                    <x-directory.chip :on="$app->is_enabled" role="switch" aria-checked="{{ $app->is_enabled ? 'true' : 'false' }}" wire:click="toggle({{ $app->id }})">{{ $app->is_enabled ? __('directory.apps.on') : __('directory.apps.off') }}</x-directory.chip>
                    <button type="button" class="icon-btn" wire:click="move({{ $app->id }}, 'up')" @disabled($loop->first) aria-label="{{ __('directory.move_up') }}">{!! icon_svg('bx-chevron-up', 'size-4') !!}</button>
                    <button type="button" class="icon-btn" wire:click="move({{ $app->id }}, 'down')" @disabled($loop->last) aria-label="{{ __('directory.move_down') }}">{!! icon_svg('bx-chevron-down', 'size-4') !!}</button>
                    <button type="button" class="btn-ghost btn-sm" wire:click="edit({{ $app->id }})">{{ __('directory.edit') }}</button>
                </div>
            </li>
        @empty
            <li class="card text-center text-ink/70">{{ __('directory.apps.none') }}</li>
        @endforelse
    </ul>

    @if ($editing)
        <x-directory.drawer :title="$editId ? __('directory.apps.edit') : __('directory.apps.new')">
            <form wire:submit="save" id="app-form" class="space-y-5">
                {{-- Live preview --}}
                <div>
                    <p class="eyebrow mb-2 !text-ink/70">{{ __('directory.apps.preview') }}</p>
                    <div class="max-w-xs">@include('livewire.admin.directory.tile-preview', ['tile' => $preview])</div>
                    <p class="mt-2 text-sm text-ink/70">
                        {{ __('directory.apps.visible_to') }}:
                        <b>{{ __('directory.apps.visibility_'.$visibility.'_long', ['permission' => $permission !== '' ? \App\Auth\Permissions::label($permission) : '…']) }}</b>
                        @if (! $enabled) · {{ __('directory.apps.hidden_disabled') }}@endif
                    </p>
                </div>

                {{-- Kind --}}
                <div>
                    <span class="label">{{ __('directory.apps.kind') }}</span>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('directory.apps.kind') }}">
                        @foreach ($kinds as $k)
                            {{-- A saved tile offers only what it may become: a module tile stays one, the others swap between link and "coming soon". --}}
                            @continue($editId ? ($k === 'native') !== ($kind === 'native') : $k === 'native' && $nativeModules === [] && $kind !== 'native')
                            <x-directory.chip :on="$kind === $k" role="radio" aria-checked="{{ $kind === $k ? 'true' : 'false' }}" wire:click="$set('kind', '{{ $k }}')">{{ __('directory.apps.kinds.'.$k) }}</x-directory.chip>
                        @endforeach
                    </div>
                    <span class="hint">{{ __('directory.apps.kind_hint_'.$kind) }}</span>
                    <x-directory.error for="kind" />
                </div>

                {{-- Key --}}
                @if ($kind === 'native')
                    <div>
                        <label class="label" for="a-module">{{ __('directory.apps.module') }}</label>
                        <select id="a-module" class="field" wire:model.live="key" @disabled($editId)>
                            <option value="">—</option>
                            @foreach ($nativeModules as $moduleKey => $module)<option value="{{ $moduleKey }}">{{ $moduleKey }}</option>@endforeach
                            @if ($editId)<option value="{{ $key }}">{{ $key }}</option>@endif
                        </select>
                        <x-directory.error for="key" />
                    </div>
                @else
                    <div>
                        <label class="label" for="a-key">{{ __('admin.departments.key') }}</label>
                        <input id="a-key" class="field font-mono" wire:model="key" autocomplete="off" autocapitalize="none" spellcheck="false" @disabled($editId)>
                        @unless ($editId)<span class="hint">{{ __('admin.departments.key_hint') }}</span>@endunless
                        <x-directory.error for="key" />
                    </div>
                @endif

                {{-- Texts --}}
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($languages as $language)
                        <div wire:key="a-name-{{ $language }}">
                            <label class="label" for="a-name-{{ $language }}">{{ __('directory.name_in', ['language' => __('directory.languages.'.$language) === 'directory.languages.'.$language ? strtoupper($language) : __('directory.languages.'.$language)]) }}</label>
                            <input id="a-name-{{ $language }}" class="field" wire:model.live.debounce.300ms="names.{{ $language }}" autocomplete="off">
                        </div>
                    @endforeach
                    @foreach ($languages as $language)
                        <div wire:key="a-desc-{{ $language }}">
                            <label class="label" for="a-desc-{{ $language }}">{{ __('directory.description_in', ['language' => __('directory.languages.'.$language) === 'directory.languages.'.$language ? strtoupper($language) : __('directory.languages.'.$language)]) }}</label>
                            <input id="a-desc-{{ $language }}" class="field" wire:model.live.debounce.300ms="descriptions.{{ $language }}" autocomplete="off">
                        </div>
                    @endforeach
                </div>
                <x-directory.error for="names" />

                {{-- Icon --}}
                <div>
                    <label class="label" for="a-icon-q">{{ __('directory.apps.icon') }}: <code>{{ $icon }}</code></label>
                    <input id="a-icon-q" type="search" class="field" wire:model.live.debounce.250ms="iconQuery" placeholder="{{ __('directory.apps.icon_search') }}" autocomplete="off">
                    <div class="mt-2 grid max-h-48 grid-cols-6 gap-1.5 overflow-y-auto rounded-2xl bg-soft/50 p-2 sm:grid-cols-8" role="listbox" aria-label="{{ __('directory.apps.icon') }}">
                        @forelse ($iconResults as $name)
                            <button type="button" role="option" aria-selected="{{ $icon === $name ? 'true' : 'false' }}" title="{{ $name }}" wire:click="pickIcon('{{ $name }}')" wire:key="icon-{{ $name }}"
                                @class(['flex size-11 items-center justify-center rounded-xl transition', 'bg-brand text-on-brand' => $icon === $name, 'hover:bg-surface' => $icon !== $name])>{!! icon_svg($name, 'size-5') !!}<span class="sr-only">{{ $name }}</span></button>
                        @empty
                            <p class="col-span-full p-3 text-sm text-ink/70">{{ __('ui.palette.none') }}</p>
                        @endforelse
                    </div>
                    <x-directory.error for="icon" />
                </div>

                {{-- Colour --}}
                <div class="flex flex-wrap items-center gap-4">
                    <label class="flex min-h-11 cursor-pointer items-center gap-3 font-bold">
                        <input type="checkbox" class="size-5 accent-[var(--brand)]" wire:model.live="customColor"> {{ __('directory.apps.custom_color') }}
                    </label>
                    @if ($customColor)
                        <input type="color" class="h-11 w-16 cursor-pointer rounded-xl border border-line bg-surface p-1" wire:model.live="color" aria-label="{{ __('admin.departments.color') }}">
                    @else
                        <span class="text-sm text-ink/70">{{ __('directory.apps.accent_color') }}</span>
                    @endif
                    <x-directory.error for="color" />
                </div>

                {{-- Link --}}
                @if ($kind === 'link')
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="label" for="a-url">URL</label>
                            <input id="a-url" class="field" wire:model.live.debounce.400ms="url" placeholder="https://" autocomplete="off" autocapitalize="none" inputmode="url">
                            <x-directory.error for="url" />
                        </div>
                        <div>
                            <label class="label" for="a-open">{{ __('directory.apps.open_in') }}</label>
                            <select id="a-open" class="field" wire:model.live="openIn">
                                <option value="blank">{{ __('directory.apps.open_blank') }}</option>
                                <option value="self">{{ __('directory.apps.open_self') }}</option>
                            </select>
                        </div>
                    </div>
                @endif

                {{-- Who sees it --}}
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="a-vis">{{ __('directory.apps.visibility') }}</label>
                        <select id="a-vis" class="field" wire:model.live="visibility">
                            @foreach (\App\Models\HubApp::VISIBILITY as $v)<option value="{{ $v }}">{{ __('directory.apps.visibility_'.$v) }}</option>@endforeach
                        </select>
                        <x-directory.error for="visibility" />
                    </div>
                    @if ($visibility === 'permission')
                        <div>
                            <label class="label" for="a-perm">{{ __('directory.apps.permission') }}</label>
                            <select id="a-perm" class="field" wire:model.live="permission">
                                <option value="">—</option>
                                @foreach ($permissions as $group => $list)
                                    <optgroup label="{{ __('permissions.groups.'.$group) === 'permissions.groups.'.$group ? ucfirst($group) : __('permissions.groups.'.$group) }}">
                                        @foreach ($list as $permissionName)<option value="{{ $permissionName }}">{{ \App\Auth\Permissions::label($permissionName) }}</option>@endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <x-directory.error for="permission" />
                        </div>
                    @endif
                </div>

                <label class="flex min-h-11 cursor-pointer items-center gap-3 font-bold">
                    <input type="checkbox" class="size-5 accent-[var(--brand)]" wire:model.live="enabled"> {{ __('directory.apps.enabled') }}
                </label>

                @if ($editId)
                    <div class="rounded-2xl border border-line/70 p-4">
                        <h3 class="text-base">{{ __('directory.apps.delete_title') }}</h3>
                        <p class="mt-1 text-sm text-ink/80">{{ __('directory.apps.can_delete') }}</p>
                        <button type="button" class="btn-danger btn-sm mt-3" wire:click="delete" wire:confirm="{{ __('directory.apps.confirm_delete') }}">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('directory.delete') }}</button>
                    </div>
                @endif
            </form>

            <x-slot:footer>
                <button type="button" class="btn" wire:click="close">{{ __('directory.cancel') }}</button>
                <button type="submit" form="app-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('directory.save') }}</button>
            </x-slot:footer>
        </x-directory.drawer>
    @endif
</x-admin.page>
