<div>
@if ($open)
    <div class="fixed inset-0 z-[55] flex justify-end max-md:items-end" role="dialog" aria-modal="true" aria-label="{{ __('rooms.sheet.dialog') }}" @keydown.escape.window="$wire.close()">
        <div class="absolute inset-0 bg-black/35 backdrop-blur-[2px]" wire:click="close"></div>

        <div class="glass-strong sheet-in relative flex max-h-[92dvh] w-full flex-col overflow-hidden !rounded-b-none !rounded-t-3xl md:max-h-dvh md:w-[28rem] md:!rounded-e-none md:!rounded-s-3xl md:!rounded-t-none"
            x-data x-init="$nextTick(() => $el.querySelector('[data-autofocus]')?.focus())">
            <div class="flex items-start justify-between gap-3 border-b border-line/70 px-5 py-4">
                <div class="min-w-0">
                    <p class="eyebrow !text-ink/70">{{ match (true) { $mode === 'cancel' => __('rooms.sheet.cancel_title'), $mode === 'decide' => __('rooms.sheet.decide_title'), $mode === 'form' && $bookingId => __('rooms.sheet.edit_title'), $mode === 'form' => __('rooms.sheet.new_title'), default => __('rooms.sheet.details_title') } }}</p>
                    @if ($mode !== 'form' && $booking)<h2 class="mt-0.5 break-words text-2xl">{{ $booking->title }}</h2>@endif
                </div>
                <button type="button" class="icon-btn shrink-0" wire:click="close" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                @if ($problems)
                    <div class="mb-4 rounded-2xl border border-bad/30 bg-bad/10 px-4 py-3 text-sm font-semibold text-bad" role="alert">
                        <ul class="space-y-1">@foreach ($problems as $p)<li class="flex items-start gap-2">{!! icon_svg('bx-error', 'size-4 mt-0.5 shrink-0') !!}<span>{{ $p }}</span></li>@endforeach</ul>
                    </div>
                @endif

                {{-- ── Details (like the entry page of the old system) ───────────────────── --}}
                @if ($mode === 'view' && $booking)
                    <dl class="space-y-3 text-[15px]">
                        @if ($booking->isTentative())
                            <div class="flex items-center gap-2 rounded-xl border-2 border-dashed border-warn/60 bg-warn/10 px-3 py-2 font-bold text-warn">{!! icon_svg('bx-hourglass', 'size-4') !!}{{ __('rooms.status.tentative') }}</div>
                        @endif
                        @foreach ([
                            [__('rooms.fields.when'), $booking->localStart()->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY').' · '.$booking->localStart()->format('H:i').' – '.$booking->localEnd()->format('H:i')],
                            [__('rooms.fields.duration'), \App\Services\Rooms\Zone::duration($booking->durationMinutes())],
                            [__('rooms.fields.room'), $booking->room->label().($booking->room->area ? ' · '.$booking->room->area->label() : '')],
                        ] as [$label, $value])
                            <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ $label }}</dt><dd class="font-semibold">{{ $value }}</dd></div>
                        @endforeach
                        <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.type') }}</dt>
                            <dd>@if ($booking->type)<span class="inline-flex items-center gap-2 rounded-full px-2.5 py-0.5 text-sm font-bold" style="background: {{ $booking->type->color }}; color: {{ $booking->type->textColor() }}">{{ $booking->type->label() }}</span>@else—@endif</dd></div>
                        <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.for') }}</dt><dd class="font-semibold">{{ $booking->owner?->name ?? '—' }}</dd></div>
                        @if ($booking->attendees)<div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.attendees') }}</dt><dd class="font-semibold">{{ $booking->attendees }}</dd></div>@endif
                        @if ($booking->description)<div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.description') }}</dt><dd class="whitespace-pre-line">{{ $booking->description }}</dd></div>@endif
                        <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.status') }}</dt><dd class="font-semibold">{{ __('rooms.status.'.$booking->status) }}</dd></div>
                        @if ($booking->series)
                            <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.repeat') }}</dt><dd class="flex items-start gap-1.5">{!! icon_svg('bx-repeat', 'mt-1 size-4 shrink-0') !!}<span>{{ \App\Livewire\Rooms\BookingSheet::repeatText($booking->series->rule) }}@if ($booking->series_exception) · <em class="text-ink/70">{{ __('rooms.sheet.exception') }}</em>@endif</span></dd></div>
                        @endif
                        @if ($booking->decided_at)
                            <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.decision') }}</dt><dd>{{ $booking->decider?->name }} · {{ local_dt($booking->decided_at) }}@if ($booking->decision_note)<br><span class="text-ink/75">{{ $booking->decision_note }}</span>@endif</dd></div>
                        @endif
                        <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.created_by') }}</dt><dd>{{ $booking->creator?->name ?? '—' }}</dd></div>
                        <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.last_update') }}</dt><dd>{{ local_dt($booking->updated_at) }}</dd></div>
                        @if ($booking->editor && $booking->editor->id !== $booking->creator?->id)
                            <div class="grid grid-cols-[8rem_1fr] gap-2"><dt class="font-bold text-ink/65">{{ __('rooms.fields.modified_by') }}</dt><dd>{{ $booking->editor->name }}</dd></div>
                        @endif
                    </dl>

                {{-- ── Cancel ─────────────────────────────────────────────────────────────── --}}
                @elseif ($mode === 'cancel' && $booking)
                    <p class="text-ink/80">{{ __('rooms.sheet.cancel_lead') }}</p>
                    @if ($booking->series_id)
                        <fieldset class="mt-4 space-y-2">
                            <legend class="label">{{ __('rooms.sheet.scope') }}</legend>
                            @foreach (['this' => 'scope_this', 'following' => 'scope_following', 'all' => 'scope_all'] as $value => $label)
                                <label class="flex min-h-11 items-center gap-3 rounded-xl border border-line bg-surface/60 px-3"><input type="radio" wire:model="scope" value="{{ $value }}" class="size-4 accent-[var(--brand)]">{{ __('rooms.sheet.'.$label) }}</label>
                            @endforeach
                        </fieldset>
                    @endif

                {{-- ── Approve or reject ──────────────────────────────────────────────────── --}}
                @elseif ($mode === 'decide' && $booking)
                    <p class="text-ink/80">{{ __('rooms.sheet.decide_lead', ['name' => $booking->owner?->name ?? '—']) }}</p>
                    @if ($booking->series_id)
                        <fieldset class="mt-4 space-y-2">
                            <legend class="label">{{ __('rooms.sheet.scope') }}</legend>
                            @foreach (['this' => 'decide_this', 'all' => 'decide_all'] as $value => $label)
                                <label class="flex min-h-11 items-center gap-3 rounded-xl border border-line bg-surface/60 px-3"><input type="radio" wire:model="scope" value="{{ $value }}" class="size-4 accent-[var(--brand)]">{{ __('rooms.sheet.'.$label) }}</label>
                            @endforeach
                        </fieldset>
                    @endif
                    <div class="mt-4">
                        <label class="label" for="bs-note">{{ __('rooms.fields.note') }}</label>
                        <textarea id="bs-note" class="field !min-h-24 py-2" rows="3" wire:model="note" maxlength="500" placeholder="{{ __('rooms.sheet.note_hint') }}"></textarea>
                    </div>

                {{-- ── The form: new or change ────────────────────────────────────────────── --}}
                @elseif ($mode === 'form')
                    <form wire:submit="save" id="booking-form" class="space-y-4">
                        @if ($approval ?? false)
                            <div class="flex items-start gap-2 rounded-xl border-2 border-dashed border-warn/60 bg-warn/10 px-3 py-2 text-sm font-semibold text-warn">{!! icon_svg('bx-hourglass', 'mt-0.5 size-4 shrink-0') !!}{{ __('rooms.sheet.needs_approval') }}</div>
                        @endif
                        @if ($bookingId && $booking?->series_id)
                            <fieldset class="space-y-2">
                                <legend class="label">{{ __('rooms.sheet.scope') }}</legend>
                                @foreach (['this' => 'scope_this', 'following' => 'scope_following', 'all' => 'scope_all'] as $value => $label)
                                    <label class="flex min-h-11 items-center gap-3 rounded-xl border border-line bg-surface/60 px-3"><input type="radio" wire:model="scope" value="{{ $value }}" class="size-4 accent-[var(--brand)]">{{ __('rooms.sheet.'.$label) }}</label>
                                @endforeach
                                @if ($scope !== 'this')<p class="hint">{{ __('rooms.sheet.scope_days_kept') }}</p>@endif
                            </fieldset>
                        @endif

                        <div>
                            <label class="label" for="bs-title">{{ __('rooms.fields.title') }}</label>
                            <input id="bs-title" class="field" type="text" wire:model="title" maxlength="160" required data-autofocus autocomplete="off">
                        </div>
                        <div>
                            <label class="label" for="bs-room">{{ __('rooms.fields.room') }}</label>
                            <select id="bs-room" class="field" wire:model.live="roomId">
                                @foreach ($rooms->groupBy('area_id') as $group)
                                    @if ($rooms->pluck('area_id')->unique()->count() > 1)<optgroup label="{{ $group->first()->area?->label() }}">@endif
                                    @foreach ($group as $r)<option value="{{ $r->id }}">{{ $r->label() }} ({{ __('rooms.calendar.people', ['count' => $r->capacity]) }})</option>@endforeach
                                    @if ($rooms->pluck('area_id')->unique()->count() > 1)</optgroup>@endif
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label" for="bs-date">{{ __('rooms.fields.date') }}</label>
                            <input id="bs-date" class="field" type="date" wire:model="date" required @if ($scope !== 'this' && $bookingId) disabled @endif>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="label" for="bs-start">{{ __('rooms.fields.start') }}</label>
                                <select id="bs-start" class="field" wire:model.live="start">@foreach ($times['starts'] as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                            </div>
                            <div>
                                <label class="label" for="bs-end">{{ __('rooms.fields.end') }}</label>
                                <select id="bs-end" class="field" wire:model="end">@foreach ($times['ends'] as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="label" for="bs-type">{{ __('rooms.fields.type') }}</label>
                                <select id="bs-type" class="field" wire:model="typeId">@foreach ($types as $type)<option value="{{ $type->id }}">{{ $type->label() }}</option>@endforeach</select>
                            </div>
                            <div>
                                <label class="label" for="bs-att">{{ __('rooms.fields.attendees') }}</label>
                                <input id="bs-att" class="field" type="number" min="1" max="{{ $room?->capacity ?? 5000 }}" wire:model="attendees" inputmode="numeric">
                            </div>
                        </div>
                        @if ($owners->isNotEmpty())
                            <div>
                                <label class="label" for="bs-owner">{{ __('rooms.sheet.book_for') }}</label>
                                <select id="bs-owner" class="field" wire:model="ownerId">
                                    <option value="">{{ __('rooms.sheet.book_for_me') }}</option>
                                    @foreach ($owners as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                        <div>
                            <label class="label" for="bs-desc">{{ __('rooms.fields.description') }}</label>
                            <textarea id="bs-desc" class="field !min-h-20 py-2" rows="3" wire:model="description" maxlength="2000"></textarea>
                        </div>

                        @if ($canRepeat ?? false)
                            <fieldset class="rounded-2xl border border-line bg-surface/40 p-3" x-data>
                                <legend class="label px-1">{{ __('rooms.fields.repeat') }}</legend>
                                <select class="field" wire:model.live="freq" aria-label="{{ __('rooms.fields.repeat') }}">
                                    <option value="">{{ __('rooms.repeat.none') }}</option>
                                    @foreach (\App\Services\Rooms\Recurrence::FREQUENCIES as $f)<option value="{{ $f }}">{{ __('rooms.repeat.freq.'.$f) }}</option>@endforeach
                                </select>
                                @if ($freq !== '')
                                    <div class="mt-3 space-y-3">
                                        <div class="flex items-center gap-2">
                                            <label class="text-sm font-bold" for="bs-int">{{ __('rooms.repeat.every') }}</label>
                                            <input id="bs-int" type="number" min="1" max="52" class="field !w-20" wire:model="interval" inputmode="numeric">
                                            <span class="text-sm font-semibold">{{ __('rooms.repeat.unit.'.$freq) }}</span>
                                        </div>
                                        @if ($freq === 'weekly')
                                            <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('rooms.repeat.on_days') }}">
                                                @foreach (range(1, 7) as $wd)
                                                    <label class="chip cursor-pointer has-[:checked]:!border-brand has-[:checked]:!bg-brand has-[:checked]:!text-on-brand"><input type="checkbox" class="sr-only" wire:model="weekdays" value="{{ $wd }}">{{ \Carbon\CarbonImmutable::parse('2026-12-14')->addDays($wd - 1)->locale(app()->getLocale())->isoFormat('dd') }}</label>
                                                @endforeach
                                            </div>
                                        @endif
                                        @if ($freq === 'monthly')
                                            <div class="space-y-1.5">
                                                @foreach (['absolute', 'relative'] as $mm)
                                                    <label class="flex min-h-10 items-center gap-3 rounded-xl border border-line bg-surface/60 px-3 text-sm"><input type="radio" wire:model="monthMode" value="{{ $mm }}" class="size-4 accent-[var(--brand)]">{{ __('rooms.repeat.month_'.$mm) }}</label>
                                                @endforeach
                                            </div>
                                        @endif
                                        <div class="space-y-1.5">
                                            <label class="flex min-h-10 items-center gap-3 text-sm font-bold"><input type="radio" wire:model.live="repeatEnd" value="until" class="size-4 accent-[var(--brand)]">{{ __('rooms.repeat.until') }}</label>
                                            @if ($repeatEnd === 'until')<input type="date" class="field" wire:model="until" aria-label="{{ __('rooms.repeat.until') }}">@endif
                                            <label class="flex min-h-10 items-center gap-3 text-sm font-bold"><input type="radio" wire:model.live="repeatEnd" value="count" class="size-4 accent-[var(--brand)]">{{ __('rooms.repeat.times') }}</label>
                                            @if ($repeatEnd === 'count')<input type="number" min="1" max="366" class="field !w-28" wire:model="count" inputmode="numeric" aria-label="{{ __('rooms.repeat.times') }}">@endif
                                        </div>
                                        <p class="hint">{{ __('rooms.repeat.hint') }}</p>
                                    </div>
                                @endif
                            </fieldset>
                        @endif
                    </form>
                @endif
            </div>

            {{-- ── Actions ──────────────────────────────────────────────────────────────── --}}
            <div class="flex flex-wrap items-center gap-2 border-t border-line/70 px-5 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                @if ($mode === 'view' && $booking)
                    @if ($can['edit'] ?? false)<button type="button" class="btn-primary" wire:click="edit">{!! icon_svg('bx-pencil', 'size-4') !!}{{ __('rooms.sheet.edit') }}</button>@endif
                    @if ($can['approve'] ?? false)<button type="button" class="btn-primary" wire:click="askDecide">{!! icon_svg('bxs-badge-check', 'size-4') !!}{{ __('rooms.sheet.decide') }}</button>@endif
                    @if ($can['copy'] ?? false)<button type="button" class="btn" wire:click="copy">{!! icon_svg('bx-copy', 'size-4') !!}{{ __('rooms.sheet.copy') }}</button>@endif
                    <a href="{{ route('rooms.ics', $booking) }}" class="btn">{!! icon_svg('bx-calendar-plus', 'size-4') !!}{{ __('rooms.sheet.export') }}</a>
                    @if ($can['edit'] ?? false)<button type="button" class="btn-danger ms-auto" wire:click="askCancel">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('rooms.sheet.cancel') }}</button>@endif
                @elseif ($mode === 'cancel')
                    <button type="button" class="btn-danger" wire:click="confirmCancel" wire:loading.attr="disabled">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('rooms.sheet.cancel_confirm') }}</button>
                    <button type="button" class="btn" wire:click="back">{{ __('rooms.sheet.keep') }}</button>
                @elseif ($mode === 'decide')
                    <button type="button" class="btn-primary" wire:click="approve" wire:loading.attr="disabled">{!! icon_svg('bx-check', 'size-4') !!}{{ __('rooms.sheet.approve') }}</button>
                    <button type="button" class="btn-danger" wire:click="reject" wire:loading.attr="disabled">{!! icon_svg('bx-x', 'size-4') !!}{{ __('rooms.sheet.reject') }}</button>
                    <button type="button" class="btn-ghost ms-auto" wire:click="back">{{ __('rooms.sheet.back') }}</button>
                @elseif ($mode === 'form')
                    <button type="submit" form="booking-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">{!! icon_svg('bx-check', 'size-4') !!}{{ ($approval ?? false) ? __('rooms.sheet.request') : __('rooms.sheet.save') }}</button>
                    <button type="button" class="btn-ghost" wire:click="{{ $bookingId ? 'back' : 'close' }}">{{ __('rooms.sheet.back') }}</button>
                @endif
            </div>
        </div>
    </div>
@endif
</div>
