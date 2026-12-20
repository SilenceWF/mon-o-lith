<div class="flex min-h-0 flex-1 flex-col">
    <div class="px-5 pb-3 pt-5 pe-14">
        <h2 class="text-xl">{{ __('appearance.title') }}</h2>
        <p class="mt-0.5 text-sm text-muted">{{ __('appearance.lead') }}</p>
    </div>

    <div class="min-h-0 flex-1 space-y-6 overflow-y-auto px-5 pb-5">
        {{-- How everything looks and feels --}}
        <section aria-labelledby="st-title">
            <h3 id="st-title" class="eyebrow mb-1">{{ __('appearance.style') }}</h3>
            <p class="mb-2 text-sm text-muted">{{ __('appearance.style_lead') }}</p>
            <div class="grid grid-cols-2 gap-2.5">
                @foreach ($styles as $key)
                    <button type="button" wire:click="chooseStyle('{{ $key }}')" wire:key="style-{{ $key }}" aria-pressed="{{ $style === $key ? 'true' : 'false' }}" @class(['style-card', 'is-on' => $style === $key])>
                        <span class="sp" data-preview="{{ $key }}" aria-hidden="true"><i></i><b></b><u></u></span>
                        <span class="block text-sm font-extrabold leading-tight">{{ __('appearance.styles.'.$key.'.name') }}</span>
                        <span class="block text-xs leading-snug text-muted">{{ __('appearance.styles.'.$key.'.about') }}</span>
                    </button>
                @endforeach
            </div>
        </section>

        @if ($style === 'cartoon')
            <label class="flex min-h-11 cursor-pointer items-center justify-between gap-3" x-data="{ on: localStorage.getItem('hub.fx') !== '0' }">
                <span class="font-bold">{{ __('appearance.effects') }}<span class="hint">{{ __('appearance.effects_hint') }}</span></span>
                <input type="checkbox" class="switch" x-model="on" @change="localStorage.setItem('hub.fx', on ? '1' : '0')">
            </label>
        @endif

        @if (in_array($style, ['minimal', 'cartoon', 'pastel'], true))
            <p class="rounded-2xl bg-soft/70 p-4 text-sm text-ink/80">{{ __('appearance.own_background') }}</p>
        @else
        {{-- Swatches: built-in, the company's, mine --}}
        @foreach (['builtin' => __('appearance.groups.builtin'), 'company' => __('appearance.groups.company')] as $group => $title)
            @if (count($catalog[$group]))
                <section aria-labelledby="bg-{{ $group }}">
                    <h3 id="bg-{{ $group }}" class="eyebrow mb-2">{{ $title }}</h3>
                    <div class="grid grid-cols-3 gap-2.5">
                        @foreach ($catalog[$group] as $item)
                            @include('livewire.appearance-swatch', ['item' => $item, 'active' => $active])
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        <section aria-labelledby="bg-mine">
            <h3 id="bg-mine" class="eyebrow mb-2">{{ __('appearance.groups.mine') }}</h3>
            @if ($signedIn)
                <div class="grid grid-cols-3 gap-2.5">
                    @if ($catalog['mine'])
                        @include('livewire.appearance-swatch', ['item' => $catalog['mine'], 'active' => $active])
                    @endif
                    <label class="swatch swatch-add cursor-pointer" wire:loading.class="opacity-60" wire:target="upload">
                        {!! icon_svg('bx-image-add', 'size-6') !!}
                        <span class="text-xs font-bold">{{ __('appearance.upload') }}</span>
                        <input type="file" wire:model="upload" accept="image/jpeg,image/png,image/webp" class="sr-only">
                    </label>
                </div>
                <p class="hint">{{ __('appearance.upload_hint', ['mb' => $maxMb]) }}</p>
                @error('upload')<p class="mt-2 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                @if ($catalog['mine'])
                    <button type="button" class="btn-ghost btn-sm mt-2 !text-bad" wire:click="removeUpload" wire:confirm="{{ __('appearance.remove_confirm') }}">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('appearance.remove') }}</button>
                @endif
            @else
                <div class="rounded-2xl bg-soft/70 p-4">
                    <p class="text-sm text-ink/80">{{ __('appearance.guest_hint') }}</p>
                    <button type="button" class="btn-primary btn-sm mt-3" @click="$dispatch('hub:signin')">{{ __('ui.auth.sign_in') }}</button>
                </div>
            @endif
        </section>

        {{-- One colour --}}
        <section aria-labelledby="bg-colour">
            <h3 id="bg-colour" class="eyebrow mb-2">{{ __('appearance.solid') }}</h3>
            <div class="flex items-center gap-3">
                <label class="relative inline-flex size-11 shrink-0 cursor-pointer overflow-hidden rounded-xl border border-line" style="background: {{ $color }}">
                    <span class="sr-only">{{ __('appearance.solid') }}</span>
                    <input type="color" wire:model="color" class="absolute inset-0 size-full cursor-pointer opacity-0">
                </label>
                <button type="button" wire:click="useColor" @class(['btn btn-sm', 'chip-on' => $active === 'solid'])>{{ __('appearance.use_colour') }}</button>
            </div>
            @error('color')<p class="mt-2 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
        </section>

        {{-- How it looks: previewed instantly in the browser, kept when released --}}
        <section aria-labelledby="bg-adjust" class="space-y-4">
            <h3 id="bg-adjust" class="eyebrow">{{ __('appearance.adjust') }}</h3>
            <div>
                <label for="bg-dim" class="label flex justify-between"><span>{{ __('appearance.soften') }}</span><span class="font-normal text-muted" x-text="$wire.dim + '%'"></span></label>
                <input id="bg-dim" type="range" min="0" max="{{ \App\Support\Backgrounds::MAX_DIM }}" step="1" wire:model="dim" class="range"
                    @input="window.hubStage?.adjust({ dim: +$event.target.value })" @change="$wire.saveAdjustments()">
                <span class="hint">{{ __('appearance.soften_hint') }}</span>
            </div>
            @if ($style === 'glass')
            <div>
                <label for="bg-glass" class="label flex justify-between"><span>{{ __('appearance.glass_blur') }}</span><span class="font-normal text-muted" x-text="$wire.glass + ' px'"></span></label>
                <input id="bg-glass" type="range" min="0" max="{{ \App\Support\Backgrounds::MAX_GLASS }}" step="1" wire:model="glass" class="range"
                    @input="window.hubStage?.glass(+$event.target.value)" @change="$wire.saveAdjustments()">
                <span class="hint">{{ __('appearance.glass_blur_hint') }}</span>
            </div>
            @endif
            <div>
                <label for="bg-blur" class="label flex justify-between"><span>{{ __('appearance.blur') }}</span><span class="font-normal text-muted" x-text="$wire.blur + ' px'"></span></label>
                <input id="bg-blur" type="range" min="0" max="{{ \App\Support\Backgrounds::MAX_BLUR }}" step="1" wire:model="blur" class="range"
                    @input="window.hubStage?.adjust({ blur: +$event.target.value })" @change="$wire.saveAdjustments()">
            </div>
            <label class="flex min-h-11 cursor-pointer items-center justify-between gap-3">
                <span class="font-bold">{{ __('appearance.motion') }}<span class="hint">{{ __('appearance.motion_hint') }}</span></span>
                <input type="checkbox" wire:model="drift" class="switch" @change="window.hubStage?.drift($event.target.checked)">
            </label>
        </section>
        @endif
    </div>

    <div class="flex items-center justify-between border-t border-line/70 px-5 py-3">
        <button type="button" class="btn-ghost btn-sm" wire:click="resetAll">{!! icon_svg('bx-revision', 'size-4') !!}{{ __('appearance.reset') }}</button>
        <span class="text-xs text-muted" wire:loading.delay wire:target="choose,useColor,saveAdjustments,upload">{{ __('appearance.saving') }}</span>
    </div>
</div>
