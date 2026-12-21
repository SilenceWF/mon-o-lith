<div>
    <div class="no-print">
        @include('livewire.rooms.partials.subnav', ['current' => 'stickers'])
        <h1 class="text-3xl sm:text-4xl">{{ __('rooms.checkin.stickers.title') }}</h1>
        <p class="mt-1 max-w-3xl text-ink/75">{{ __('rooms.checkin.stickers.lead') }}</p>
        @unless ($qrReady)
            <p class="mt-4 max-w-3xl rounded-2xl border border-bad/40 bg-bad/10 p-4 font-semibold text-bad" role="alert">{{ __('assets.labels.no_library') }}</p>
        @endunless
        <div class="mt-4 flex flex-wrap items-center gap-2">
            <button type="button" class="btn-primary" onclick="window.print()" @disabled($stickers->isEmpty())>{!! icon_svg('bx-printer', 'size-5') !!}{{ __('assets.labels.print') }}</button>
            <a class="btn-ghost" href="{{ route('rooms.manage') }}" wire:navigate>{{ __('rooms.checkin.stickers.settings') }}</a>
        </div>
        <ul class="mt-4 space-y-1">
            @foreach ($rooms as $r)
                <li wire:key="st-{{ $r->id }}" class="flex flex-wrap items-center gap-3">
                    <span class="font-bold">{{ $r->label() }}</span>
                    <span @class(['tag', '!bg-ok/15 !text-ok' => $r->checkinOn()])>{{ $r->checkinOn() ? __('rooms.checkin.stickers.on', ['minutes' => $r->checkin_minutes]) : __('rooms.checkin.stickers.off') }}</span>
                    <button type="button" class="btn-ghost btn-sm" wire:click="rotate({{ $r->id }})" wire:confirm="{{ __('rooms.checkin.stickers.rotate_confirm', ['room' => $r->label()]) }}">{{ __('rooms.checkin.stickers.rotate') }}</button>
                </li>
            @endforeach
        </ul>
    </div>

    {{-- the sheet: black on white whatever the theme, so it prints and scans well --}}
    <div class="sticker-sheet sticker-sheet-large mt-6">
        @foreach ($stickers as $s)
            <figure class="sticker" wire:key="sk-{{ $s['room']->id }}">
                <div class="sticker-qr">{!! $s['svg'] !!}</div>
                <figcaption>
                    <strong>{{ $s['room']->label() }}</strong>
                    <small>{{ __('rooms.checkin.stickers.scan') }}</small>
                </figcaption>
            </figure>
        @endforeach
    </div>
</div>
