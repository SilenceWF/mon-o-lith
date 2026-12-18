{{-- A tile exactly as it looks on the home page (same markup as resources/views/livewire/home.blade.php), but not clickable. --}}
@php($color = $tile->color ?: setting('branding.colors.light.primary', '#F08A24'))
@if ($tile->kind === 'soon')
    <div class="tile-soon" aria-hidden="true">
        <span class="flex size-12 items-center justify-center rounded-2xl" style="background: {{ $color }}; color: {{ contrast_color($color) }}">{!! icon_svg($tile->icon, 'size-6') !!}</span>
        <div>
            <div class="flex items-center gap-2 text-lg font-extrabold">{{ $tile->label() }}<span class="tag">{{ __('ui.home.soon') }}</span></div>
            <p class="mt-0.5 text-sm text-ink/70">{{ $tile->blurb() }}</p>
        </div>
    </div>
@else
    <div class="tile group" aria-hidden="true">
        <div class="flex items-start justify-between">
            <span class="flex size-12 items-center justify-center rounded-2xl shadow-md" style="background: {{ $color }}; color: {{ contrast_color($color) }}">{!! icon_svg($tile->icon, 'size-6') !!}</span>
            @unless ($tile->isInternal() || $tile->open_in === 'self')
                <span class="text-ink/50">{!! icon_svg('bx-link-external', 'size-5') !!}</span>
            @endunless
        </div>
        <div>
            <div class="text-lg font-extrabold">{{ $tile->label() }}</div>
            @if ($tile->blurb())<p class="mt-0.5 text-sm text-ink/70">{{ $tile->blurb() }}</p>@endif
        </div>
    </div>
@endif
