<div>
    @include('livewire.rooms.partials.subnav', ['current' => 'manage'])
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-3xl sm:text-4xl">{{ __('rooms.manage.title') }}</h1>
        <div class="glass inline-flex !rounded-xl p-1" role="tablist">
            @foreach (['rooms', 'areas', 'types'] as $t)
                <button type="button" role="tab" wire:click="setTab('{{ $t }}')" aria-selected="{{ $tab === $t ? 'true' : 'false' }}"
                    @class(['min-h-9 rounded-lg px-4 text-sm font-bold', 'bg-brand text-on-brand' => $tab === $t, 'text-ink/75 hover:bg-soft/70' => $tab !== $t])>{{ __('rooms.manage.tab_'.$t) }}</button>
            @endforeach
        </div>
    </div>

    @if ($error)
        <div class="mt-4 rounded-2xl border border-bad/30 bg-bad/10 px-4 py-3 font-semibold text-bad" role="alert">{{ $error }}</div>
    @endif

    {{-- ── Rooms, grouped by area: like "Rooms in HQ" of the old system ───────────────── --}}
    @if ($tab === 'rooms')
        <div class="mt-4 flex justify-end"><button type="button" class="btn-primary" wire:click="newRoom">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('rooms.manage.new_room') }}</button></div>
        @forelse ($areas as $area)
            <section class="mt-5" wire:key="area-{{ $area->id }}">
                <h2 class="mb-2 text-xl">{{ __('rooms.manage.rooms_in', ['area' => $area->label()]) }}</h2>
                <div class="glass !rounded-2xl">
                    <div class="overflow-x-auto rounded-2xl">
                    <table class="w-full min-w-[56rem] text-start text-[15px]">
                        <thead class="border-b border-line/70 bg-surface/40 text-xs font-extrabold uppercase tracking-wide text-ink/70">
                            <tr>
                                <th class="px-4 py-3 text-start">{{ __('rooms.fields.room') }}</th><th class="px-4 py-3 text-start">{{ __('rooms.fields.description') }}</th>
                                <th class="px-4 py-3 text-start">{{ __('rooms.fields.capacity') }}</th><th class="px-4 py-3 text-start">{{ __('rooms.fields.admin_email') }}</th>
                                <th class="px-4 py-3 text-start">{{ __('rooms.fields.invalid_types') }}</th><th class="px-4 py-3 text-start">{{ __('rooms.manage.rules') }}</th><th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($area->rooms as $room)
                                <tr class="border-b border-line/50 last:border-0" wire:key="room-{{ $room->id }}">
                                    <td class="px-4 py-3 font-extrabold">{{ $room->label() }}@unless ($room->is_active) <span class="tag ms-1">{{ __('rooms.manage.inactive') }}</span>@endunless</td>
                                    <td class="px-4 py-3 text-ink/80">{{ $room->blurb() }}</td>
                                    <td class="px-4 py-3 tabular-nums">{{ $room->capacity }}</td>
                                    <td class="px-4 py-3 text-ink/80">{{ $room->admin_email }}</td>
                                    <td class="px-4 py-3">@foreach ($room->blockedTypes as $bt)<span class="tag">{{ $bt->label() }}</span> @endforeach</td>
                                    <td class="px-4 py-3 text-sm text-ink/75">
                                        {{ $room->open_time }}–{{ $room->close_time }}@if ($room->requires_approval) · <span class="font-bold text-warn">{{ __('rooms.manage.approval') }}</span>@endif@if ($room->department) · {{ $room->department->label() }}@endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex justify-end gap-1">
                                            <button type="button" class="icon-btn" wire:click="moveRoom({{ $room->id }}, -1)" aria-label="{{ __('rooms.manage.up') }}">{!! icon_svg('bx-chevron-up', 'size-4') !!}</button>
                                            <button type="button" class="icon-btn" wire:click="moveRoom({{ $room->id }}, 1)" aria-label="{{ __('rooms.manage.down') }}">{!! icon_svg('bx-chevron-down', 'size-4') !!}</button>
                                            <button type="button" class="btn btn-sm" wire:click="editRoom({{ $room->id }})">{!! icon_svg('bx-pencil', 'size-4') !!}{{ __('rooms.sheet.edit') }}</button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-center text-ink/70">{{ __('rooms.manage.no_rooms_in_area') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    </div>
                </div>
            </section>
        @empty
            <div class="card mt-5 text-center text-ink/75">{{ __('rooms.manage.need_area') }}</div>
        @endforelse

    {{-- ── Areas ──────────────────────────────────────────────────────────────────────── --}}
    @elseif ($tab === 'areas')
        <div class="mt-4 flex justify-end"><button type="button" class="btn-primary" wire:click="newArea">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('rooms.manage.new_area') }}</button></div>
        <div class="mt-4 space-y-2">
            @foreach ($areas as $area)
                <div class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-5 py-3" wire:key="areas-{{ $area->id }}">
                    <span class="font-extrabold">{{ $area->label() }}</span><span class="text-sm text-ink/70">{{ trans_choice('rooms.manage.room_count', $area->rooms->count(), ['count' => $area->rooms->count()]) }}</span>
                    <div class="ms-auto flex gap-2">
                        <button type="button" class="btn btn-sm" wire:click="editArea({{ $area->id }})">{{ __('rooms.sheet.edit') }}</button>
                        <button type="button" class="btn-danger btn-sm" wire:click="deleteArea({{ $area->id }})" wire:confirm="{{ __('rooms.manage.confirm_delete') }}">{{ __('rooms.manage.delete') }}</button>
                    </div>
                </div>
            @endforeach
        </div>

    {{-- ── Booking types ──────────────────────────────────────────────────────────────── --}}
    @else
        <div class="mt-4 flex justify-end"><button type="button" class="btn-primary" wire:click="newType">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('rooms.manage.new_type') }}</button></div>
        <div class="mt-4 space-y-2">
            @foreach ($types as $type)
                <div class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-5 py-3" wire:key="type-{{ $type->id }}">
                    <span class="size-6 rounded-lg" style="background: {{ $type->color }}"></span>
                    <span class="font-extrabold">{{ $type->label() }}</span>
                    @if ($type->is_external)<span class="tag">{{ __('rooms.manage.external') }}</span>@endif
                    <span class="text-sm text-ink/70">{{ trans_choice('rooms.manage.booking_count', (int) ($bookingCounts[$type->id] ?? 0), ['count' => (int) ($bookingCounts[$type->id] ?? 0)]) }}</span>
                    <div class="ms-auto flex gap-2">
                        <button type="button" class="btn btn-sm" wire:click="editType({{ $type->id }})">{{ __('rooms.sheet.edit') }}</button>
                        <button type="button" class="btn-danger btn-sm" wire:click="deleteType({{ $type->id }})" wire:confirm="{{ __('rooms.manage.confirm_delete') }}">{{ __('rooms.manage.delete') }}</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ── The edit form (slide-over) ─────────────────────────────────────────────────── --}}
    @if ($editing)
        <div class="fixed inset-0 z-[55] flex justify-end" role="dialog" aria-modal="true" aria-label="{{ __('rooms.manage.edit_dialog') }}" @keydown.escape.window="$wire.cancel()">
            <div class="absolute inset-0 bg-black/35 backdrop-blur-[2px]" wire:click="cancel"></div>
            <div class="glass-strong sheet-in relative flex h-dvh w-full flex-col overflow-hidden !rounded-none md:w-[34rem] md:!rounded-s-3xl" x-data x-init="$nextTick(() => $el.querySelector('[data-autofocus]')?.focus())">
                <div class="flex items-center justify-between gap-3 border-b border-line/70 px-5 py-4">
                    <h2 class="text-2xl">{{ $editId ? __('rooms.manage.edit_'.$editing) : __('rooms.manage.new_'.$editing) }}</h2>
                    <button type="button" class="icon-btn" wire:click="cancel" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
                </div>

                <form class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4" id="manage-form" wire:submit="save{{ ucfirst($editing) }}">
                    @foreach ($errors->all() as $e)<p class="rounded-xl bg-bad/10 px-3 py-2 text-sm font-semibold text-bad">{{ $e }}</p>@endforeach

                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label" for="m-nel">{{ __('rooms.manage.name_el') }}</label><input id="m-nel" class="field" wire:model="f.name_el" maxlength="120" data-autofocus></div>
                        <div><label class="label" for="m-nen">{{ __('rooms.manage.name_en') }}</label><input id="m-nen" class="field" wire:model="f.name_en" maxlength="120"></div>
                    </div>

                    @if ($editing === 'room')
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="label" for="m-del">{{ __('rooms.manage.desc_el') }}</label><input id="m-del" class="field" wire:model="f.desc_el" maxlength="300"></div>
                            <div><label class="label" for="m-den">{{ __('rooms.manage.desc_en') }}</label><input id="m-den" class="field" wire:model="f.desc_en" maxlength="300"></div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="label" for="m-area">{{ __('rooms.fields.area') }}</label>
                                <select id="m-area" class="field" wire:model="f.area_id">@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->label() }}</option>@endforeach</select></div>
                            <div><label class="label" for="m-cap">{{ __('rooms.fields.capacity') }}</label><input id="m-cap" type="number" min="1" class="field" wire:model="f.capacity" inputmode="numeric"></div>
                        </div>
                        <div><label class="label" for="m-eq">{{ __('rooms.fields.equipment') }}</label><input id="m-eq" class="field" wire:model="f.equipment" placeholder="projector, whiteboard"><span class="hint">{{ __('rooms.manage.equipment_hint') }}</span></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="label" for="m-dep">{{ __('rooms.manage.department') }}</label>
                                <select id="m-dep" class="field" wire:model="f.department_id"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach</select></div>
                            <div><label class="label" for="m-mail">{{ __('rooms.fields.admin_email') }}</label><input id="m-mail" type="email" class="field" wire:model="f.admin_email"></div>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div><label class="label" for="m-open">{{ __('rooms.manage.open') }}</label><input id="m-open" type="time" class="field" wire:model="f.open_time"></div>
                            <div><label class="label" for="m-close">{{ __('rooms.manage.close') }}</label><input id="m-close" type="time" class="field" wire:model="f.close_time"></div>
                            <div><label class="label" for="m-slot">{{ __('rooms.manage.slot') }}</label>
                                <select id="m-slot" class="field" wire:model="f.slot_minutes">@foreach (\App\Livewire\Rooms\Manage::SLOTS as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach</select></div>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div><label class="label" for="m-maxd">{{ __('rooms.manage.max_duration') }}</label><input id="m-maxd" type="number" min="1" class="field" wire:model="f.max_duration_minutes" placeholder="—"></div>
                            <div><label class="label" for="m-notice">{{ __('rooms.manage.min_notice') }}</label><input id="m-notice" type="number" min="0" class="field" wire:model="f.min_notice_minutes"></div>
                            <div><label class="label" for="m-adv">{{ __('rooms.manage.max_advance') }}</label><input id="m-adv" type="number" min="1" class="field" wire:model="f.max_advance_days" placeholder="—"></div>
                        </div>
                        <div>
                            <label class="label" for="m-checkin">{{ __('rooms.manage.checkin') }}</label>
                            <select id="m-checkin" class="field" wire:model="f.checkin_minutes">
                                @foreach (\App\Livewire\Rooms\Manage::CHECKIN as $m)<option value="{{ $m }}">{{ $m === 0 ? __('rooms.manage.checkin_off') : __('rooms.manage.checkin_after', ['minutes' => $m]) }}</option>@endforeach
                            </select>
                            <span class="hint">{{ __('rooms.manage.checkin_hint') }}</span>
                            <x-directory.error for="f.checkin_minutes" />
                        </div>
                        @if ($types->isNotEmpty())
                            <fieldset>
                                <legend class="label">{{ __('rooms.fields.invalid_types') }}</legend>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($types as $type)
                                        <label class="chip cursor-pointer has-[:checked]:!border-bad has-[:checked]:!bg-bad/15 has-[:checked]:!text-bad"><input type="checkbox" class="sr-only" wire:model="f.blocked" value="{{ $type->id }}"><span class="size-3 rounded" style="background: {{ $type->color }}"></span>{{ $type->label() }}</label>
                                    @endforeach
                                </div>
                                <span class="hint">{{ __('rooms.manage.blocked_hint') }}</span>
                            </fieldset>
                        @endif
                        <div class="space-y-2">
                            @foreach (['requires_approval' => 'approval_toggle', 'display_titles' => 'titles_toggle', 'is_active' => 'active_toggle'] as $field => $label)
                                <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('rooms.manage.'.$label) }}</span><input type="checkbox" class="switch" wire:model="f.{{ $field }}"></label>
                            @endforeach
                        </div>

                        @if ($editedRoom)
                            <div class="rounded-2xl border border-line bg-surface/40 p-3" x-data="{ copied: false }">
                                <p class="label">{{ __('rooms.manage.display_link') }}</p>
                                <div class="flex gap-2">
                                    <input class="field !text-xs" readonly value="{{ $editedRoom->displayUrl() }}" aria-label="{{ __('rooms.manage.display_link') }}" @focus="$el.select()">
                                    <button type="button" class="btn btn-sm" @click="navigator.clipboard?.writeText(@js($editedRoom->displayUrl())); copied = true; setTimeout(() => copied = false, 1800)"><span x-show="!copied">{{ __('rooms.manage.copy') }}</span><span x-show="copied" x-cloak>{{ __('rooms.manage.copied') }}</span></button>
                                </div>
                                <p class="hint">{{ __('rooms.manage.display_hint') }}</p>
                                <button type="button" class="btn-ghost btn-sm mt-1" wire:click="regenerateLink({{ $editedRoom->id }})" wire:confirm="{{ __('rooms.manage.confirm_regenerate') }}">{!! icon_svg('bx-refresh', 'size-4') !!}{{ __('rooms.manage.regenerate') }}</button>
                            </div>
                        @endif
                    @elseif ($editing === 'type')
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="label" for="m-color">{{ __('rooms.manage.color') }}</label><input id="m-color" type="color" class="field !p-1" wire:model="f.color"></div>
                            <label class="mt-6 flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('rooms.manage.external') }}</span><input type="checkbox" class="switch" wire:model="f.is_external"></label>
                        </div>
                    @endif
                </form>

                <div class="flex flex-wrap items-center gap-2 border-t border-line/70 px-5 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                    <button type="submit" form="manage-form" class="btn-primary">{!! icon_svg('bx-check', 'size-4') !!}{{ __('rooms.sheet.save') }}</button>
                    <button type="button" class="btn-ghost" wire:click="cancel">{{ __('rooms.sheet.back') }}</button>
                    @if ($editing === 'room' && $editId)<button type="button" class="btn-danger ms-auto" wire:click="deleteRoom({{ $editId }})" wire:confirm="{{ __('rooms.manage.confirm_delete') }}">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('rooms.manage.delete') }}</button>@endif
                </div>
            </div>
        </div>
    @endif
</div>
