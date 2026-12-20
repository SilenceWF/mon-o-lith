<section class="glass !rounded-3xl p-5" wire:poll.visible.60s aria-label="{{ __('boards.widget.title') }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 text-lg font-extrabold">{!! icon_svg('bx-customize', 'size-5') !!}{{ __('boards.widget.title') }}</h2>
        <a href="{{ route('boards.index') }}" wire:navigate class="btn-ghost btn-sm">{{ __('boards.widget.open_all') }}{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</a>
    </div>
    <ul class="mt-3 grid gap-2 sm:grid-cols-2">
        @foreach ($items as $b)
            @php($new = $b->owner_id !== $me->id && $b->rev > (int) ($reads[$b->id] ?? 0))
            <li wire:key="bf-{{ $b->id }}">
                <a href="{{ route('boards.show', $b) }}" wire:navigate class="flex items-center gap-3 rounded-xl bg-soft/70 px-3 py-2 transition hover:bg-soft">
                    <span class="text-brand">{!! icon_svg($b->pinned ? 'bxs-pin' : ['department' => 'bx-group', 'everyone' => 'bx-news'][$b->scope] ?? 'bx-customize', 'size-5') !!}</span>
                    <span class="min-w-0 flex-1"><span class="block truncate font-bold">{{ $b->title }}</span>
                        <span class="block text-sm text-ink/70">{{ $b->scope === 'department' ? __('boards.scopes.department') : __('boards.scopes.everyone') }} · {{ local_dt($b->updated_at, 'd/m H:i') }}</span></span>
                    @if ($new)<span class="tag !bg-brand !text-on-brand">{{ __('boards.updated') }}</span>@endif
                </a>
            </li>
        @endforeach
    </ul>
</section>
