{{-- Opens the appearance panel (resources/views/partials/appearance-panel.blade.php). --}}
<button type="button" class="icon-btn" x-data @click="$dispatch('hub:appearance')" title="{{ __('appearance.title') }}" aria-label="{{ __('appearance.title') }}" aria-haspopup="dialog">
    {!! icon_svg('bx-palette', 'size-[18px]') !!}
</button>
