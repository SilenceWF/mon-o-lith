<div wire:poll.visible.30s>
    @include('livewire.planner.partials-subnav', ['current' => 'reminders'])
    <h1 class="text-3xl sm:text-4xl">{{ __('planner.nav.reminders') }}</h1>

    <form wire:submit="add" class="glass mt-5 space-y-4 !rounded-2xl p-4 sm:p-5">
        <div>
            <label class="label" for="rem-title">{{ __('planner.reminders.what') }}</label>
            <input id="rem-title" class="field" wire:model="title" maxlength="160" autocomplete="off" placeholder="{{ __('planner.reminders.placeholder') }}">
            @error('title')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="label" for="rem-date">{{ __('planner.reminders.date') }}</label>
                <input id="rem-date" type="date" class="field" wire:model="date">
            </div>
            <div>
                <label class="label" for="rem-time">{{ __('planner.reminders.time') }}</label>
                <input id="rem-time" type="time" class="field" wire:model="time">
            </div>
            <div>
                <label class="label" for="rem-repeat">{{ __('planner.reminders.repeat') }}</label>
                <select id="rem-repeat" class="field" wire:model="repeat">
                    <option value="">{{ __('planner.reminders.repeats.none') }}</option>
                    @foreach (\App\Models\Reminder::REPEATS as $r)<option value="{{ $r }}">{{ __('planner.reminders.repeats.'.$r) }}</option>@endforeach
                </select>
            </div>
            <div class="flex items-end">
                @if ($canEmail)
                    <label class="flex min-h-11 items-center gap-2 text-sm font-bold"><input type="checkbox" class="size-5 accent-brand" wire:model="email">{{ __('planner.reminders.email') }}</label>
                @else
                    <p class="pb-2 text-sm text-ink/65">{{ __('planner.reminders.email_off') }}</p>
                @endif
            </div>
        </div>
        @error('date')<p class="text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
        @error('time')<p class="text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
        <div>
            <label class="label" for="rem-notes">{{ __('planner.reminders.notes') }}</label>
            <textarea id="rem-notes" class="field !min-h-20 py-2" wire:model="notes" maxlength="2000"></textarea>
        </div>
        <button class="btn-primary">{!! icon_svg('bx-bell-plus', 'size-5') !!}{{ __('planner.reminders.add_button') }}</button>
    </form>

    <section class="mt-7" aria-labelledby="rem-coming">
        <h2 id="rem-coming" class="eyebrow mb-2">{{ __('planner.reminders.coming') }} · {{ $coming->count() }}</h2>
        <ul class="space-y-2">
            @forelse ($coming as $r)
                <li class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-4 py-3" wire:key="rc-{{ $r->id }}">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-soft text-brand">{!! icon_svg($r->repeat ? 'bx-repeat' : 'bx-bell', 'size-5') !!}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-bold">{{ $r->title }}</p>
                        <p class="text-sm text-ink/70">{{ long_date($r->remind_at) }}, {{ local_dt($r->remind_at, 'H:i') }}@if ($r->repeat) · {{ __('planner.reminders.repeats.'.$r->repeat) }}@endif @if ($r->send_email) · {!! icon_svg('bx-envelope', 'inline size-4') !!}<span class="sr-only">{{ __('planner.reminders.email') }}</span>@endif</p>
                    </div>
                    <button type="button" class="icon-btn !size-9 text-bad" wire:click="remove({{ $r->id }})" wire:confirm="{{ __('planner.reminders.delete_confirm') }}" aria-label="{{ __('planner.reminders.delete', ['title' => $r->title]) }}">{!! icon_svg('bx-trash', 'size-5') !!}</button>
                </li>
            @empty
                <li class="glass !rounded-2xl p-6 text-center text-ink/70">{{ __('planner.reminders.none') }}</li>
            @endforelse
        </ul>
    </section>

    @if ($sent->isNotEmpty())
        <section class="mt-7" aria-labelledby="rem-sent">
            <h2 id="rem-sent" class="eyebrow mb-2">{{ __('planner.reminders.sent') }}</h2>
            <ul class="space-y-2">
                @foreach ($sent as $r)
                    <li class="glass flex flex-wrap items-center gap-3 !rounded-2xl px-4 py-3" wire:key="rs-{{ $r->id }}">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-soft text-muted">{!! icon_svg('bx-check-circle', 'size-5') !!}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-bold">{{ $r->title }}</p>
                            <p class="text-sm text-ink/70">{{ long_date($r->remind_at) }}, {{ local_dt($r->remind_at, 'H:i') }}</p>
                        </div>
                        <button type="button" class="btn btn-sm" wire:click="snooze({{ $r->id }}, 'hour')">{{ __('planner.reminders.again_hour') }}</button>
                        <button type="button" class="btn btn-sm" wire:click="snooze({{ $r->id }}, 'tomorrow')">{{ __('planner.reminders.again_tomorrow') }}</button>
                        <button type="button" class="icon-btn !size-9 text-bad" wire:click="remove({{ $r->id }})" aria-label="{{ __('planner.reminders.delete', ['title' => $r->title]) }}">{!! icon_svg('bx-trash', 'size-5') !!}</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
