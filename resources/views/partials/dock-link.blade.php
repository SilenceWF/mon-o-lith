<a href="{{ route($item->route) }}" wire:navigate class="dock-link" title="{{ __($item->label) }}" @if ($item->isCurrent()) aria-current="page" @endif>
    <span class="dock-icon">{!! icon_svg($item->icon, 'size-5') !!}</span>
    <span class="dock-label">{{ __($item->label) }}</span>
</a>
