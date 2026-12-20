{{-- The "give it back" sheet. Needs $return (the open loan being returned or null), and the ReturnsItems trait on the component. --}}
@if ($return)
    @php($vehicle = $return->asset->isVehicle())
    <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="return-title" @keydown.escape.window="$wire.closeReturn()">
        <div class="absolute inset-0 bg-black/35" wire:click="closeReturn"></div>
        <form wire:submit="confirmReturn" class="glass-strong sheet-in relative w-full max-w-md space-y-4 !rounded-3xl p-6" x-data x-trap.noscroll="true">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="eyebrow !text-ink/70">{{ __('assets.return_form.title') }}</p>
                    <h2 id="return-title" class="mt-0.5 text-2xl">{{ $return->asset->name }}</h2>
                    @if ($return->user_id !== auth()->id())<p class="text-sm text-ink/75">{{ __('assets.return_form.for', ['name' => $return->holder?->name ?? '—']) }}</p>@endif
                </div>
                <button type="button" class="icon-btn shrink-0" wire:click="closeReturn" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
            </div>
            @if ($vehicle)
                <div>
                    <label class="label" for="ret-fuel">{{ __('assets.fuel.now') }}</label>
                    <select id="ret-fuel" class="field" wire:model="returnFuel" required>
                        <option value="">{{ __('assets.fuel.choose') }}</option>
                        @foreach (\App\Models\AssetLoan::FUEL as $f)<option value="{{ $f }}">{{ __('assets.fuel.'.$f) }}</option>@endforeach
                    </select>
                    @if ($return->fuel_out)<span class="hint">{{ __('assets.fuel.was', ['level' => __('assets.fuel.'.$return->fuel_out)]) }}</span>@endif
                </div>
            @endif
            <div>
                <label class="label" for="ret-note">{{ __('assets.return_form.note') }}</label>
                <textarea id="ret-note" class="field !min-h-20 py-2" wire:model="returnNote" maxlength="300" placeholder="{{ __('assets.return_form.note_hint') }}"></textarea>
            </div>
            @foreach ($returnProblems as $problem)<p class="text-sm font-semibold text-bad" role="alert">{{ $problem }}</p>@endforeach
            <div class="flex justify-end gap-2">
                <button type="button" class="btn" wire:click="closeReturn">{{ __('assets.cancel') }}</button>
                <button class="btn-primary">{!! icon_svg('bx-check', 'size-5') !!}{{ __('assets.return_form.confirm') }}</button>
            </div>
        </form>
    </div>
@endif
