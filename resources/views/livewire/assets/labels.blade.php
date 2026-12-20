<div>
    <div class="no-print">
        @include('livewire.assets.partials.subnav', ['current' => 'labels'])
        <h1 class="text-3xl sm:text-4xl">{{ __('assets.labels.title') }}</h1>
        <p class="mt-1 max-w-3xl text-ink/75">{{ __('assets.labels.intro') }}</p>
        @unless ($qrReady)
            <p class="mt-4 max-w-3xl rounded-2xl border border-bad/40 bg-bad/10 p-4 font-semibold text-bad" role="alert">{{ __('assets.labels.no_library') }}</p>
        @endunless

        <div class="glass mt-5 flex flex-wrap items-end gap-x-6 gap-y-3 !rounded-2xl p-4">
            <fieldset>
                <legend class="label">{{ __('assets.labels.which') }}</legend>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="$set('category', '')" aria-pressed="{{ $category === '' ? 'true' : 'false' }}" @class(['chip', '!border-brand !bg-brand !text-on-brand' => $category === ''])>{{ __('assets.labels.all') }}</button>
                    @foreach ($categories as $c)
                        <button type="button" wire:click="$set('category', '{{ $c->key }}')" aria-pressed="{{ $category === $c->key ? 'true' : 'false' }}" wire:key="lc-{{ $c->id }}" @class(['chip', '!border-brand !bg-brand !text-on-brand' => $category === $c->key])>{!! icon_svg($c->icon, 'size-4') !!}{{ $c->label() }}</button>
                    @endforeach
                </div>
            </fieldset>
            <fieldset>
                <legend class="label">{{ __('assets.labels.size') }}</legend>
                <div class="flex gap-2">
                    @foreach (['large', 'small'] as $sz)
                        <button type="button" wire:click="$set('size', '{{ $sz }}')" aria-pressed="{{ $size === $sz ? 'true' : 'false' }}" @class(['chip', '!border-brand !bg-brand !text-on-brand' => $size === $sz])>{{ __('assets.labels.sizes.'.$sz) }}</button>
                    @endforeach
                </div>
            </fieldset>
            <div class="ms-auto flex flex-wrap items-center gap-2">
                <span class="text-sm font-bold text-ink/75" role="status">{{ __('assets.labels.count', ['count' => $labels->count()]) }}</span>
                <button type="button" class="btn btn-sm" wire:click="selectAll">{{ __('assets.labels.select_all') }}</button>
                <button type="button" class="btn btn-sm" wire:click="selectNone({{ json_encode($assets->pluck('id')->all()) }})">{{ __('assets.labels.select_none') }}</button>
                <button type="button" class="btn-primary" onclick="window.print()" @disabled($labels->isEmpty())>{!! icon_svg('bx-printer', 'size-5') !!}{{ __('assets.labels.print') }}</button>
            </div>
        </div>

        {{-- what is on the sheet --}}
        <ul class="mt-4 flex flex-wrap gap-2" aria-label="{{ __('assets.labels.which') }}">
            @foreach ($assets as $a)
                <li wire:key="lt-{{ $a->id }}"><label class="chip cursor-pointer"><input type="checkbox" class="size-4 accent-brand" wire:click="toggle({{ $a->id }})" @checked(! in_array($a->id, $off, true))>{{ $a->name }}@if ($a->tag) <span class="text-ink/65">· {{ $a->tag }}</span>@endif</label></li>
            @endforeach
        </ul>
    </div>

    {{-- the sheet: black on white whatever the theme, so it prints and scans well --}}
    <div class="sticker-sheet sticker-sheet-{{ $size }} mt-6" aria-hidden="false">
        @forelse ($labels as $l)
            <figure class="sticker" wire:key="lb-{{ $l['asset']->id }}">
                <div class="sticker-qr">{!! $l['svg'] !!}</div>
                <figcaption>
                    <strong>{{ $l['asset']->name }}</strong>
                    @if ($l['asset']->tag)<span>{{ $l['asset']->tag }}</span>@endif
                    <small>{{ __('assets.labels.scan') }} · {{ $l['asset']->code }}</small>
                </figcaption>
            </figure>
        @empty
            <p class="no-print glass !rounded-2xl p-6 text-center text-ink/75">{{ __('assets.labels.empty') }}</p>
        @endforelse
    </div>
</div>
