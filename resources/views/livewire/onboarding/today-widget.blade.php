<section class="glass !rounded-3xl p-5" wire:poll.visible.60s aria-label="{{ __('onboarding.widget.title') }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 text-lg font-extrabold">{!! icon_svg('bx-user-plus', 'size-5') !!}{{ __('onboarding.widget.title') }}</h2>
        <a href="{{ route('onboarding.index') }}" wire:navigate class="btn-ghost btn-sm">{{ __('onboarding.widget.open') }}{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</a>
    </div>
    @if ($mine)
        <p class="mt-3 font-semibold"><a class="underline" href="{{ route('onboarding.show', $mine) }}" wire:navigate>{{ __('onboarding.widget.mine', ['done' => $done, 'total' => $total]) }}</a></p>
    @endif
    @if ($count > 0)
        <p class="mt-3 text-sm font-bold">{{ trans_choice('onboarding.widget.waiting', $count, ['count' => $count]) }}</p>
        <ul class="mt-2 space-y-1.5">
            @foreach ($waiting as $item)
                <li wire:key="ow-{{ $item->id }}" class="rounded-xl bg-soft/70 px-3 py-2"><a class="font-bold underline" href="{{ route('onboarding.show', $item->onboarding_id) }}" wire:navigate>{{ $item->label() }}</a> <span class="text-sm text-ink/70">· {{ $item->onboarding->user->name }}</span></li>
            @endforeach
        </ul>
    @endif
</section>
