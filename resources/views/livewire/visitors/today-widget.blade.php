<section class="glass !rounded-3xl p-5" wire:poll.visible.30s aria-label="{{ __('visitors.widget.title') }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 text-lg font-extrabold">{!! icon_svg('bx-id-card', 'size-5') !!}{{ __('visitors.widget.title') }}</h2>
        <a href="{{ route($desk ? 'visitors.desk' : 'visitors.index') }}" wire:navigate class="btn-ghost btn-sm">{{ __($desk ? 'visitors.widget.open_desk' : 'visitors.widget.open') }}{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</a>
    </div>
    @if ($desk)
        <p class="mt-3 flex flex-wrap gap-2 text-sm font-bold"><span class="tag">{{ __('visitors.desk.count_expected', ['count' => $expected]) }}</span><span class="tag !bg-ok/15 !text-ok">{{ __('visitors.desk.count_onsite', ['count' => $onSite]) }}</span></p>
    @endif
    @if ($list->isEmpty())
        <p class="mt-3 text-ink/70">{{ __('visitors.widget.none') }}</p>
    @else
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
            @foreach ($list as $v)
                <li class="flex items-center gap-3 rounded-xl bg-soft/70 px-3 py-2" wire:key="vw-{{ $v->id }}">
                    <span class="text-brand">{!! icon_svg($v->arrived_at ? 'bx-check-circle' : 'bx-id-card', 'size-5') !!}</span>
                    <div class="min-w-0">
                        <p class="truncate font-bold">{{ $v->name }}@if ($v->company) <span class="font-normal text-ink/70">· {{ $v->company }}</span>@endif</p>
                        <p class="text-sm text-ink/70">{{ $v->expected_time ?: __('visitors.no_time') }} · {{ $v->arrived_at ? ($v->left_at ? __('visitors.status.left') : __('visitors.status.arrived')) : __('visitors.status.expected') }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
