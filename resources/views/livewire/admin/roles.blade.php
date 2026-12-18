<x-admin.page :title="__('directory.roles.title')" :lead="__('directory.roles.lead')">
    <div class="mb-4 flex justify-end">
        <button type="button" class="btn-primary btn-sm" wire:click="create">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('directory.roles.new') }}</button>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($roles as $role)
            <button type="button" wire:key="role-{{ $role->id }}" wire:click="edit({{ $role->id }})" x-glint class="tile text-start">
                <div class="flex items-start justify-between gap-2">
                    <span class="flex size-11 items-center justify-center rounded-2xl text-white shadow-md" style="background: {{ $role->color }}; color: {{ contrast_color($role->color) }}">{!! icon_svg($role->isAdmin() ? 'crown' : 'shield-check', 'size-5') !!}</span>
                    <span class="flex flex-wrap justify-end gap-1">
                        @if ($role->is_system)<span class="tag">{{ __('directory.roles.system') }}</span>@endif
                        <span class="tag">{{ trans_choice('directory.roles.people', $role->users_count, ['count' => $role->users_count]) }}</span>
                    </span>
                </div>
                <div>
                    <div class="text-lg font-extrabold">{{ $role->label() }}</div>
                    <p class="mt-0.5 line-clamp-2 text-sm text-ink/70">{{ loc($role->description) }}</p>
                    <p class="mt-2 text-xs font-bold text-ink/60">{{ $role->isAdmin() ? __('directory.roles.all_permissions') : trans_choice('directory.roles.permissions_count', $role->grants->count(), ['count' => $role->grants->count()]) }}</p>
                </div>
            </button>
        @endforeach
    </div>

    @if ($editing)
        <x-directory.drawer :title="$editId ? __('directory.roles.edit') : __('directory.roles.new')">
            <form wire:submit="save" id="role-form" class="space-y-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($languages as $language)
                        <div>
                            <label class="label" for="r-name-{{ $language }}">{{ __('directory.name_in', ['language' => __('directory.languages.'.$language) === 'directory.languages.'.$language ? strtoupper($language) : __('directory.languages.'.$language)]) }}</label>
                            <input id="r-name-{{ $language }}" class="field" wire:model="names.{{ $language }}" autocomplete="off">
                        </div>
                    @endforeach
                </div>
                <x-directory.error for="names" />
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($languages as $language)
                        <div>
                            <label class="label" for="r-desc-{{ $language }}">{{ __('directory.description_in', ['language' => __('directory.languages.'.$language) === 'directory.languages.'.$language ? strtoupper($language) : __('directory.languages.'.$language)]) }}</label>
                            <textarea id="r-desc-{{ $language }}" rows="2" class="field py-2" wire:model="descriptions.{{ $language }}"></textarea>
                        </div>
                    @endforeach
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="r-key">{{ __('admin.departments.key') }}</label>
                        <input id="r-key" class="field font-mono" wire:model="key" autocomplete="off" autocapitalize="none" spellcheck="false" @disabled($editId)>
                        @unless ($editId)<span class="hint">{{ __('directory.roles.key_hint') }}</span>@endunless
                        <x-directory.error for="key" />
                    </div>
                    <div>
                        <label class="label" for="r-color">{{ __('admin.departments.color') }}</label>
                        <input id="r-color" type="color" class="h-11 w-16 cursor-pointer rounded-xl border border-line bg-surface p-1" wire:model="color">
                        <x-directory.error for="color" />
                    </div>
                </div>

                {{-- The permission matrix --}}
                <div>
                    <h3 class="text-base">{{ __('directory.roles.matrix') }}</h3>
                    @if ($isAdminRole)
                        <p class="mt-1 rounded-2xl bg-soft/70 p-3 text-sm font-semibold text-ink/80">{{ __('directory.roles.admin_fixed') }}</p>
                    @else
                        <p class="mt-1 text-sm text-ink/70">{{ __('directory.roles.matrix_hint') }}</p>
                    @endif
                    <div class="mt-3 space-y-4">
                        @foreach ($groups as $group => $permissions)
                            <fieldset class="rounded-2xl border border-line/70 p-3" wire:key="group-{{ $group }}">
                                <legend class="flex items-center gap-2 px-1 text-sm font-extrabold">
                                    {{ __('permissions.groups.'.$group) === 'permissions.groups.'.$group ? ucfirst($group) : __('permissions.groups.'.$group) }}
                                    @unless ($isAdminRole)
                                        <button type="button" class="chip !min-h-7 !px-2.5 !text-xs" wire:click="toggleGroup('{{ $group }}')">{{ __('directory.roles.toggle_all') }}</button>
                                    @endunless
                                </legend>
                                <div class="grid gap-x-4 sm:grid-cols-2">
                                    @foreach ($permissions as $permission)
                                        <label class="flex min-h-11 cursor-pointer items-center gap-3 py-1" wire:key="perm-{{ $permission }}">
                                            <input type="checkbox" class="size-5 shrink-0 accent-[var(--brand)]" value="{{ $permission }}"
                                                @if ($isAdminRole) checked disabled @else wire:model="selected" @endif>
                                            <span class="min-w-0"><span class="block text-sm font-semibold">{{ \App\Auth\Permissions::label($permission) }}</span><code class="block truncate text-xs text-ink/60">{{ $permission }}</code></span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                    <x-directory.error for="selected.*" />
                </div>

                @if ($editId)
                    {{-- Who holds it --}}
                    <div>
                        <h3 class="text-base">{{ __('directory.roles.holders') }} ({{ $holderTotal }})</h3>
                        <ul class="mt-2 divide-y divide-line/60">
                            @forelse ($holders as $holder)
                                <li class="flex items-center gap-2 py-2" wire:key="holder-{{ $holder->id }}-{{ $holder->pivot->department_id }}">
                                    <span class="avatar !size-8 !text-xs">{{ $holder->initials() }}</span>
                                    <span class="min-w-0 flex-1 truncate font-bold">{{ $holder->name }}</span>
                                    @if ($holder->pivot->department_id)
                                        <x-directory.badge :color="$departments[$holder->pivot->department_id] ?? '#64748B'">{{ $departmentLabels[$holder->pivot->department_id]?->label() }}</x-directory.badge>
                                    @else
                                        <span class="tag">{{ __('directory.users.whole_company') }}</span>
                                    @endif
                                </li>
                            @empty
                                <li class="py-2 text-sm text-ink/60">{{ __('directory.roles.nobody') }}</li>
                            @endforelse
                        </ul>
                        @if ($holderTotal > $holders->count())<p class="mt-1 text-sm text-ink/70">+{{ $holderTotal - $holders->count() }}</p>@endif
                    </div>

                    <div class="rounded-2xl border border-line/70 p-4">
                        <h3 class="text-base">{{ __('directory.roles.delete_title') }}</h3>
                        @if ($isSystem)
                            <p class="mt-1 text-sm text-ink/80">{{ __('directory.roles.system_cannot_delete') }}</p>
                        @elseif ($blockers)
                            <p class="mt-1 text-sm text-ink/80">{{ __('directory.roles.cannot_delete') }}</p>
                            <ul class="mt-1 list-disc space-y-0.5 ps-5 text-sm text-ink/80">@foreach ($blockers as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                        @else
                            <p class="mt-1 text-sm text-ink/80">{{ __('directory.roles.can_delete') }}</p>
                            <button type="button" class="btn-danger btn-sm mt-3" wire:click="delete" wire:confirm="{{ __('directory.roles.confirm_delete') }}">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('directory.delete') }}</button>
                        @endif
                        <x-directory.error for="delete" />
                    </div>
                @endif
            </form>

            <x-slot:footer>
                <button type="button" class="btn" wire:click="close">{{ __('directory.cancel') }}</button>
                <button type="submit" form="role-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('directory.save') }}</button>
            </x-slot:footer>
        </x-directory.drawer>
    @endif
</x-admin.page>
