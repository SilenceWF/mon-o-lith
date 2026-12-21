<section class="glass !rounded-3xl p-5" wire:poll.visible.60s aria-label="{{ __('presence.widget.title') }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 text-lg font-extrabold">{!! icon_svg('bx-buildings', 'size-5') !!}{{ __('presence.widget.title') }}</h2>
        <a href="{{ route('presence.index') }}" wire:navigate class="btn-ghost btn-sm">{{ __('presence.widget.open') }}{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</a>
    </div>
    <div class="mt-3 flex flex-wrap gap-2" role="group" aria-label="{{ __('presence.widget.title') }}">
        @foreach ($statuses as $s)
            <button type="button" wire:click="choose('{{ $s }}')" aria-pressed="{{ $mine === $s ? 'true' : 'false' }}" @class(['btn', '!border-brand !bg-brand !text-on-brand' => $mine === $s])>{!! icon_svg(['office' => 'bx-buildings', 'remote' => 'bx-home', 'away' => 'bx-trip'][$s], 'size-5') !!}{{ __('presence.statuses.'.$s) }}</button>
        @endforeach
    </div>
    <p class="mt-3 text-sm text-ink/75">
        {{ trans_choice('presence.widget.colleagues', $inOffice, ['count' => $inOffice]) }}
        @if ($canBrowse && $inOffice > 0)<a class="font-bold underline" href="{{ route('people.index', ['where' => 'office']) }}" wire:navigate>{{ __('presence.widget.see') }}</a>@endif
    </p>
</section>
