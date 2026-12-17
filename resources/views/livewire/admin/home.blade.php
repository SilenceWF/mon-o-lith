<x-admin.page :title="__('ui.nav.admin')" :lead="__('admin.home.lead')">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($sections as $key => $section)
            <a href="{{ route($section['route']) }}" wire:navigate x-glint class="tile">
                <div class="flex items-start justify-between">
                    <span class="avatar !size-12 !rounded-2xl">{!! icon_svg($section['icon'], 'size-6') !!}</span>
                    @if (($counts[$key] ?? null) !== null)
                        <span class="tag">{{ $counts[$key] }}{{ $key === 'entra' ? ' · '.__('admin.home.waiting') : '' }}</span>
                    @endif
                </div>
                <div>
                    <div class="text-lg font-extrabold">{{ __($section['label']) }}</div>
                    <p class="mt-0.5 text-sm text-ink/70">{{ __('admin.home.'.$key) }}</p>
                </div>
            </a>
        @endforeach
    </div>
</x-admin.page>
