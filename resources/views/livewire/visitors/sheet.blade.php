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
                <input id="v-date" type="date" class="field" wire:model="date" required>
                <x-directory.error for="date" />
            </div>
            <div>
                <label class="label" for="v-time">{{ __('visitors.fields.time') }}</label>
                <input id="v-time" type="time" class="field" wire:model="time">
                <x-directory.error for="time" />
            </div>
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
