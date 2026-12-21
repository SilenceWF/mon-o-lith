{{-- "Expect a visitor": shared by a host's page and the front desk. $desk: may choose the host and write down a walk-in. --}}
<x-directory.drawer :title="$editId ? __('visitors.edit') : __('visitors.expect')" close="closeSheet">
    <form wire:submit="saveVisitor" id="visitor-form" class="space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="label" for="v-name">{{ __('visitors.fields.name') }}</label>
                <input id="v-name" class="field" wire:model="name" maxlength="160" autocomplete="off" required @error('name') aria-invalid="true" @enderror>
                <x-directory.error for="name" />
            </div>
            <div>
                <label class="label" for="v-company">{{ __('visitors.fields.company') }}</label>
                <input id="v-company" class="field" wire:model="company" maxlength="160" autocomplete="off">
            </div>
            <div>
                <label class="label" for="v-phone">{{ __('visitors.fields.phone') }}</label>
                <input id="v-phone" type="tel" class="field" wire:model="phone" maxlength="40" autocomplete="off">
            </div>
            <div>
                <label class="label" for="v-date">{{ __('visitors.fields.date') }}</label>
                <input id="v-date" type="date" class="field" wire:model="date" required @disabled($dateLocked)>
                <x-directory.error for="date" />
            </div>
            <div>
                <label class="label" for="v-time">{{ __('visitors.fields.time') }}</label>
                <input id="v-time" type="time" class="field" wire:model="time">
                <x-directory.error for="time" />
            </div>
            @if (! $editId || $until !== '')
                <div>
                    <label class="label" for="v-until">{{ __('visitors.fields.until') }}</label>
                    <input id="v-until" type="date" class="field" wire:model="until">
                    <span class="hint">{{ __('visitors.pass.hint') }}</span>
                    <x-directory.error for="until" />
                </div>
                <label class="flex min-h-11 items-center justify-between gap-3 self-start rounded-xl border border-line bg-surface/60 px-3 sm:mt-6"><span class="font-semibold">{{ __('visitors.pass.weekdays_only') }}</span><input type="checkbox" class="switch" wire:model="weekdaysOnly"></label>
            @endif
            <div class="sm:col-span-2">
                <label class="label" for="v-purpose">{{ __('visitors.fields.purpose') }}</label>
                <input id="v-purpose" class="field" wire:model="purpose" maxlength="200" autocomplete="off" placeholder="{{ __('visitors.fields.purpose_hint') }}">
            </div>
            <div>
                <label class="label" for="v-plate">{{ __('visitors.fields.plate') }}</label>
                <input id="v-plate" class="field uppercase" wire:model="plate" maxlength="20" autocomplete="off" placeholder="{{ __('visitors.fields.plate_hint') }}">
            </div>
            @if ($desk)
                <div>
                    <label class="label" for="v-host">{{ __('visitors.fields.host') }}</label>
                    <select id="v-host" class="field" wire:model="hostId">
                        @foreach ($hosts as $h)<option value="{{ $h->id }}">{{ $h->name }}</option>@endforeach
                    </select>
                    <x-directory.error for="hostId" />
                </div>
            @endif
            <div class="sm:col-span-2">
                <label class="label" for="v-notes">{{ __('visitors.fields.notes') }}</label>
                <textarea id="v-notes" class="field !min-h-20 py-2" wire:model="notes" maxlength="1000"></textarea>
                <span class="hint">{{ __('visitors.fields.notes_hint') }}</span>
            </div>
        </div>
        <fieldset class="rounded-xl border border-line bg-surface/50 p-3">
            <legend class="px-1 text-sm font-bold text-ink/80">{{ __('visitors.invite.title') }}</legend>
            <p class="text-sm text-ink/75">{{ __('visitors.invite.lead') }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="v-email">{{ __('visitors.fields.email') }}</label>
                    <input id="v-email" type="email" class="field" wire:model="email" maxlength="190" autocomplete="off" inputmode="email" @error('email') aria-invalid="true" @enderror>
                    <x-directory.error for="email" />
                    <span class="hint">{{ __('visitors.invite.email_hint') }}</span>
                </div>
                @if (count($invite['locales']) > 1)
                    <div>
                        <label class="label" for="v-locale">{{ __('visitors.invite.language') }}</label>
                        <select id="v-locale" class="field" wire:model="inviteLocale">
                            @foreach ($invite['locales'] as $l)<option value="{{ $l }}">{{ strtoupper($l) }}</option>@endforeach
                        </select>
                    </div>
                @endif
            </div>
            @if ($invite['mail'])
                <label class="mt-3 flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ $invite['invited'] ? __('visitors.invite.send_again') : __('visitors.invite.send') }}<span class="block text-sm font-normal text-ink/70">{{ __('visitors.invite.send_hint') }}</span></span><input type="checkbox" class="switch" wire:model="sendInvite"></label>
            @else
                <p class="mt-3 text-sm text-ink/75">{{ __('visitors.invite.mail_off') }}</p>
            @endif
            @if ($invite['invited'])<p class="mt-2 text-sm font-semibold text-ok">{{ __('visitors.invite.sent_on', ['when' => $invite['invited']]) }}</p>@endif
            @if ($invite['url'])
                <div class="mt-3" x-data="{ copied: false }">
                    <label class="label" for="v-link">{{ __('visitors.invite.link') }}</label>
                    <div class="flex items-center gap-2">
                        <input id="v-link" class="field" readonly value="{{ $invite['url'] }}" @focus="$el.select()">
                        <button type="button" class="btn btn-sm shrink-0" @click="navigator.clipboard?.writeText(@js($invite['url'])); copied = true; setTimeout(() => copied = false, 1800)"><span x-show="!copied">{{ __('visitors.invite.copy') }}</span><span x-show="copied" x-cloak>{{ __('visitors.invite.copied') }}</span></button>
                    </div>
                    <span class="hint">{{ __('visitors.invite.code_hint', ['code' => $invite['code']]) }}</span>
                </div>
            @endif
        </fieldset>
        @if ($desk && ! $editId)
            <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('visitors.walk_in') }}<span class="block text-sm font-normal text-ink/70">{{ __('visitors.walk_in_hint') }}</span></span><input type="checkbox" class="switch" wire:model="arrivedNow"></label>
        @endif
        <p class="text-sm text-ink/70">{{ __('visitors.privacy') }}</p>
    </form>
    <x-slot:footer>
        <button type="button" class="btn-ghost btn-sm" wire:click="closeSheet">{{ __('ui.close') }}</button>
        <button type="submit" form="visitor-form" class="btn-primary btn-sm">{{ __('visitors.save') }}</button>
    </x-slot:footer>
</x-directory.drawer>
