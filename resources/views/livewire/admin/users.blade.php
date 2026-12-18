<x-admin.page :title="__('admin.users.title')" :lead="__('admin.users.lead')">
    {{-- Actions --}}
    <div class="mb-4 flex flex-wrap items-center justify-end gap-2">
        <a href="{{ route('admin.users.export') }}" class="btn btn-sm">{!! icon_svg('bx-download', 'size-4') !!}{{ __('directory.users.export') }}</a>
        @if ($canManage)
            <a href="{{ route('admin.users.import') }}" wire:navigate class="btn btn-sm">{!! icon_svg('bx-upload', 'size-4') !!}{{ __('admin.import.title') }}</a>
            <button type="button" class="btn-primary btn-sm" wire:click="create">{!! icon_svg('bx-user-plus', 'size-4') !!}{{ __('admin.users.new') }}</button>
        @endif
    </div>

    {{-- Filters --}}
    <div class="glass mb-4 flex flex-wrap items-end gap-3 !rounded-2xl p-3">
        <div class="min-w-56 flex-1">
            <label class="sr-only" for="q">{{ __('admin.users.search') }}</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 start-3 flex items-center text-muted">{!! icon_svg('bx-search', 'size-4') !!}</span>
                <input id="q" type="search" class="field !ps-10" wire:model.live.debounce.300ms="search" placeholder="{{ __('admin.users.search') }}" autocomplete="off">
            </div>
        </div>
        <div>
            <label class="sr-only" for="roleFilter">{{ __('admin.users.role') }}</label>
            <select id="roleFilter" class="field w-auto" wire:model.live="roleFilter">
                <option value="">{{ __('directory.users.all_roles') }}</option>
                @foreach ($roleOptions as $role)
                    <option value="{{ $role->id }}">{{ $role->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="sr-only" for="departmentFilter">{{ __('admin.departments.column') }}</label>
            <select id="departmentFilter" class="field w-auto" wire:model.live="departmentFilter">
                <option value="">{{ __('admin.departments.all') }}</option>
                <option value="none">{{ __('admin.users.no_department') }}</option>
                @foreach ($departmentOptions as $department)
                    <option value="{{ $department->id }}">{{ $department->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-1.5" role="group" aria-label="{{ __('directory.users.status') }}">
            @foreach (['active' => 'directory.users.status_active', 'inactive' => 'directory.users.status_inactive', 'all' => 'directory.users.status_all'] as $value => $label)
                <x-directory.chip :on="$status === $value" wire:click="$set('status', '{{ $value }}')" aria-pressed="{{ $status === $value ? 'true' : 'false' }}">{{ __($label) }}</x-directory.chip>
            @endforeach
        </div>
    </div>

    {{-- List --}}
    <ul class="space-y-2" wire:loading.class="opacity-70">
        @forelse ($users as $person)
            <li wire:key="user-{{ $person->id }}" @class(['glass flex flex-wrap items-center gap-x-4 gap-y-3 !rounded-2xl px-4 py-3', 'border border-dashed border-ink/30' => ! $person->is_active])>
                <button type="button" class="flex min-w-0 flex-1 basis-64 items-center gap-3 text-start" wire:click="edit({{ $person->id }})">
                    <span class="avatar !size-11" aria-hidden="true">{{ $person->initials() }}</span>
                    <span class="min-w-0">
                        <span class="block truncate font-extrabold">{{ $person->name }}<span class="sr-only">, {{ $canManage ? __('directory.users.edit') : __('directory.users.view') }}</span></span>
                        <span class="block truncate text-sm text-ink/70">{{ $person->email }}@if ($person->job_title) · {{ $person->job_title }}@endif</span>
                    </span>
                </button>

                <div class="flex min-w-0 flex-1 basis-64 flex-wrap gap-1.5">
                    @foreach ($person->roles as $role)
                        <x-directory.badge :color="$role->color">{{ $role->label() }}@if ($role->pivot->department_id) · {{ $departmentOptions->firstWhere('id', $role->pivot->department_id)?->label() }}@endif</x-directory.badge>
                    @endforeach
                    @foreach ($person->departments as $department)
                        <span class="tag gap-1 border border-line/70 bg-transparent" style="color: inherit"><i class="size-2 rounded-full" style="background: {{ $department->color }}"></i>{{ $department->label() }}@if ($department->pivot->is_lead) <span class="text-muted" title="{{ __('admin.users.lead_of') }}">★</span>@endif</span>
                    @endforeach
                </div>

                <div class="flex items-center gap-3 text-sm text-ink/70">
                    <span class="hidden lg:block" title="{{ __('admin.users.last_login') }}">{{ $person->last_login_at ? local_dt($person->last_login_at) : '—' }}</span>
                    @unless ($person->is_active)<span class="tag">{{ __('directory.users.status_inactive') }}</span>@endunless
                    @if ($canManage && $person->id !== auth()->id() && ($actorIsAdmin || ! $person->isAdmin()))
                        <button type="button" class="btn-ghost btn-sm" wire:click="toggleActive({{ $person->id }})"
                            @if ($person->is_active) wire:confirm="{{ __('directory.users.confirm_deactivate', ['name' => $person->name]) }}" @endif>
                            {{ $person->is_active ? __('directory.users.deactivate') : __('directory.users.reactivate') }}
                        </button>
                    @endif
                </div>
            </li>
        @empty
            <li class="card text-center text-ink/70">{{ __('directory.users.none') }}</li>
        @endforelse
    </ul>
    <x-directory.pager :paginator="$users" />

    {{-- Editor --}}
    @if ($editing)
        <x-directory.drawer :title="$editId ? ($readOnly ? __('directory.users.view') : __('directory.users.edit')) : __('admin.users.new')">
            <form wire:submit="save" id="user-form" class="space-y-5">
                @if ($readOnly)
                    <p class="rounded-2xl bg-soft/70 p-3 text-sm font-semibold text-ink/80">{{ $canManage ? __('directory.users.admin_only') : __('directory.users.read_only') }}</p>
                @endif

                <fieldset @disabled($readOnly) class="space-y-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="u-name">{{ __('admin.users.name') }}</label>
                            <input id="u-name" class="field" wire:model="name" autocomplete="off">
                            <x-directory.error for="name" />
                        </div>
                        <div>
                            <label class="label" for="u-email">Email</label>
                            <input id="u-email" type="email" class="field" wire:model="email" autocomplete="off" autocapitalize="none">
                            <x-directory.error for="email" />
                        </div>
                        <div>
                            <label class="label" for="u-title">{{ __('admin.users.job_title') }}</label>
                            <input id="u-title" class="field" wire:model="jobTitle" autocomplete="off">
                            <x-directory.error for="jobTitle" />
                        </div>
                        <div class="flex items-end">
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 font-bold">
                                <input type="checkbox" class="size-5 accent-[var(--brand)]" wire:model="isActive">
                                {{ __('admin.users.active') }}
                            </label>
                        </div>
                    </div>

                    {{-- Roles --}}
                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <h3 class="text-base">{{ __('directory.users.roles') }}</h3>
                            @unless ($readOnly)
                                <button type="button" class="btn-ghost btn-sm" wire:click="addRole">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('directory.users.add_role') }}</button>
                            @endunless
                        </div>
                        <p class="mb-3 text-sm text-ink/70">{{ __('directory.users.roles_hint') }}</p>
                        <div class="space-y-2">
                            @foreach ($roleRows as $i => $row)
                                <div class="flex flex-wrap items-center gap-2" wire:key="role-row-{{ $i }}">
                                    <select class="field min-w-40 flex-1" wire:model="roleRows.{{ $i }}.role" aria-label="{{ __('admin.users.role') }}">
                                        <option value="">—</option>
                                        @foreach ($roleOptions as $role)
                                            <option value="{{ $role->id }}" @disabled($role->id === $adminRoleId && ! $actorIsAdmin)>{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                    <select class="field min-w-40 flex-1" wire:model="roleRows.{{ $i }}.department" aria-label="{{ __('directory.users.scope') }}">
                                        <option value="">{{ __('directory.users.whole_company') }}</option>
                                        @foreach ($departmentOptions as $department)
                                            <option value="{{ $department->id }}">{{ $department->label() }}</option>
                                        @endforeach
                                    </select>
                                    @unless ($readOnly)
                                        <button type="button" class="icon-btn" wire:click="removeRole({{ $i }})" aria-label="{{ __('directory.remove') }}">{!! icon_svg('bx-trash', 'size-4') !!}</button>
                                    @endunless
                                </div>
                            @endforeach
                        </div>
                        <x-directory.error for="roleRows" />
                        <x-directory.error for="roleRows.*.role" />
                    </div>

                    {{-- Departments --}}
                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <h3 class="text-base">{{ __('admin.departments.column') }}</h3>
                            @unless ($readOnly)
                                <button type="button" class="btn-ghost btn-sm" wire:click="addDepartment">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('directory.users.add_department') }}</button>
                            @endunless
                        </div>
                        <p class="mb-3 text-sm text-ink/70">{{ __('admin.users.departments_hint') }}</p>
                        <div class="space-y-2">
                            @forelse ($departmentRows as $i => $row)
                                <div class="flex flex-wrap items-center gap-2" wire:key="dept-row-{{ $i }}">
                                    <select class="field min-w-40 flex-1" wire:model="departmentRows.{{ $i }}.department" aria-label="{{ __('directory.users.department') }}">
                                        <option value="">—</option>
                                        @foreach ($departmentOptions as $department)
                                            <option value="{{ $department->id }}">{{ $department->label() }}</option>
                                        @endforeach
                                    </select>
                                    <label class="flex min-h-11 cursor-pointer items-center gap-2 font-semibold">
                                        <input type="checkbox" class="size-5 accent-[var(--brand)]" wire:model="departmentRows.{{ $i }}.lead"> {{ __('admin.users.lead_of') }}
                                    </label>
                                    @unless ($readOnly)
                                        <button type="button" class="icon-btn" wire:click="removeDepartment({{ $i }})" aria-label="{{ __('directory.remove') }}">{!! icon_svg('bx-trash', 'size-4') !!}</button>
                                    @endunless
                                </div>
                            @empty
                                <p class="text-sm text-ink/60">{{ __('admin.users.no_department') }}</p>
                            @endforelse
                        </div>
                        <x-directory.error for="departmentRows.*.department" />
                    </div>

                    @if ($localAuth)
                        <div>
                            <label class="label" for="u-password">{{ __('directory.users.password') }}</label>
                            <input id="u-password" type="password" class="field" wire:model="password" autocomplete="new-password">
                            <span class="hint">{{ __('directory.users.password_hint') }}</span>
                            <x-directory.error for="password" />
                        </div>
                    @endif
                </fieldset>
            </form>

            <x-slot:footer>
                <button type="button" class="btn" wire:click="close">{{ $readOnly ? __('ui.close') : __('directory.cancel') }}</button>
                @unless ($readOnly)
                    <button type="submit" form="user-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('directory.save') }}</button>
                @endunless
            </x-slot:footer>
        </x-directory.drawer>
    @endif
</x-admin.page>
