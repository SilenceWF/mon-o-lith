<x-admin.page :title="__('admin.departments.title')" :lead="__('admin.departments.lead')">
    <div class="mb-4 flex justify-end">
        <button type="button" class="btn-primary btn-sm" wire:click="create">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('admin.departments.new') }}</button>
    </div>

    <ul class="space-y-2" wire:sort="reorder">
        @forelse ($departments as $department)
            <li wire:key="dept-{{ $department->id }}" wire:sort:item="{{ $department->id }}" class="glass flex flex-wrap items-center gap-x-4 gap-y-2 !rounded-2xl px-4 py-3">
                <span wire:sort:handle class="cursor-grab text-muted" title="{{ __('directory.drag') }}">{!! icon_svg('bx-dots-vertical-rounded', 'size-5') !!}</span>
                <span class="size-3.5 shrink-0 rounded-full" style="background: {{ $department->color }}"></span>
                <button type="button" class="min-w-0 flex-1 basis-48 text-start" wire:click="edit({{ $department->id }})">
                    <span class="block truncate font-extrabold">{{ $department->label() }}</span>
                    <span class="block truncate text-sm text-ink/70"><code>{{ $department->key }}</code>@if ($department->notify_email) · {{ $department->notify_email }}@endif</span>
                </button>
                <span class="tag">{{ trans_choice('admin.departments.people_count', $department->users_count, ['count' => $department->users_count]) }}</span>
                <div class="flex items-center" wire:sort:ignore>
                    <button type="button" class="icon-btn" wire:click="move({{ $department->id }}, 'up')" @disabled($loop->first) aria-label="{{ __('directory.move_up') }}">{!! icon_svg('bx-chevron-up', 'size-4') !!}</button>
                    <button type="button" class="icon-btn" wire:click="move({{ $department->id }}, 'down')" @disabled($loop->last) aria-label="{{ __('directory.move_down') }}">{!! icon_svg('bx-chevron-down', 'size-4') !!}</button>
                    <button type="button" class="btn-ghost btn-sm" wire:click="edit({{ $department->id }})">{{ __('directory.edit') }}</button>
                </div>
            </li>
        @empty
            <li class="card text-center text-ink/70">{{ __('directory.departments.none') }}</li>
        @endforelse
    </ul>

    @if ($editing)
        <x-directory.drawer :title="$editId ? __('directory.departments.edit') : __('admin.departments.new')">
            <form wire:submit="save" id="department-form" class="space-y-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($languages as $language)
                        <div>
                            <label class="label" for="d-name-{{ $language }}">{{ __('directory.name_in', ['language' => __('directory.languages.'.$language) === 'directory.languages.'.$language ? strtoupper($language) : __('directory.languages.'.$language)]) }}</label>
                            <input id="d-name-{{ $language }}" class="field" wire:model="names.{{ $language }}" autocomplete="off">
                        </div>
                    @endforeach
                </div>
                <x-directory.error for="names" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="d-key">{{ __('admin.departments.key') }}</label>
                        <input id="d-key" class="field font-mono" wire:model="key" autocomplete="off" autocapitalize="none" spellcheck="false" @disabled($editId)>
                        @unless ($editId)<span class="hint">{{ __('admin.departments.key_hint') }}</span>@endunless
                        <x-directory.error for="key" />
                    </div>
                    <div>
                        <label class="label" for="d-color">{{ __('admin.departments.color') }}</label>
                        <div class="flex items-center gap-3">
                            <input id="d-color" type="color" class="h-11 w-16 cursor-pointer rounded-xl border border-line bg-surface p-1" wire:model.live="color">
                            <span class="tag !px-3 !py-1.5 text-sm" style="background: {{ $color }}; color: {{ contrast_color($color) }}">{{ $names[$languages[0] ?? 'en'] ?? '' ?: __('admin.departments.column') }}</span>
                        </div>
                        <x-directory.error for="color" />
                    </div>
                </div>

                <div>
                    <label class="label" for="d-mail">{{ __('admin.departments.notify_email') }}</label>
                    <input id="d-mail" type="email" class="field" wire:model="notifyEmail" autocomplete="off">
                    <span class="hint">{{ __('admin.departments.notify_hint') }}</span>
                    <x-directory.error for="notifyEmail" />
                </div>

                @if ($editId)
                    <div>
                        <h3 class="text-base">{{ __('directory.departments.members') }} ({{ $members->count() }})</h3>
                        <ul class="mt-2 divide-y divide-line/60">
                            @forelse ($members as $member)
                                <li class="flex items-center gap-2 py-2" wire:key="member-{{ $member->id }}">
                                    <span class="avatar !size-8 !text-xs">{{ $member->initials() }}</span>
                                    <span class="min-w-0 flex-1"><span class="block truncate font-bold">{{ $member->name }}</span><span class="block truncate text-xs text-ink/70">{{ $member->email }}</span></span>
                                    <x-directory.chip :on="(bool) $member->pivot->is_lead" wire:click="toggleLead({{ $member->id }})" aria-pressed="{{ $member->pivot->is_lead ? 'true' : 'false' }}">★ {{ __('admin.users.lead_of') }}</x-directory.chip>
                                    <button type="button" class="icon-btn" wire:click="removeMember({{ $member->id }})" aria-label="{{ __('directory.remove') }}">{!! icon_svg('bx-user-minus', 'size-4') !!}</button>
                                </li>
                            @empty
                                <li class="py-2 text-sm text-ink/60">{{ __('directory.departments.no_members') }}</li>
                            @endforelse
                        </ul>
                        @if ($candidates->isNotEmpty())
                            <div class="mt-3 flex gap-2">
                                <select class="field flex-1" wire:model="memberToAdd" aria-label="{{ __('directory.departments.add_member') }}">
                                    <option value="">{{ __('directory.departments.add_member') }}…</option>
                                    @foreach ($candidates as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->name }} · {{ $candidate->email }}</option>@endforeach
                                </select>
                                <button type="button" class="btn" wire:click="addMember" @disabled($memberToAdd === '')>{!! icon_svg('bx-user-plus', 'size-4') !!}</button>
                            </div>
                        @endif
                    </div>

                    <div class="rounded-2xl border border-line/70 p-4">
                        <h3 class="text-base">{{ __('directory.departments.delete_title') }}</h3>
                        @if ($blockers)
                            <p class="mt-1 text-sm text-ink/80">{{ __('directory.departments.cannot_delete') }}</p>
                            <ul class="mt-1 list-disc space-y-0.5 ps-5 text-sm text-ink/80">@foreach ($blockers as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                        @else
                            <p class="mt-1 text-sm text-ink/80">{{ __('directory.departments.can_delete') }}</p>
                            <button type="button" class="btn-danger btn-sm mt-3" wire:click="delete" wire:confirm="{{ __('directory.departments.confirm_delete') }}">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('directory.delete') }}</button>
                        @endif
                        <x-directory.error for="delete" />
                    </div>
                @endif
            </form>

            <x-slot:footer>
                <button type="button" class="btn" wire:click="close">{{ __('directory.cancel') }}</button>
                <button type="submit" form="department-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('directory.save') }}</button>
            </x-slot:footer>
        </x-directory.drawer>
    @endif
</x-admin.page>
