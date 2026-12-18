{{-- One background in the grid. The preview for both themes is in CSS variables; the theme picks one. --}}
<button type="button" wire:click="choose('{{ $item['type'] }}', '{{ $item['type'] === 'upload' ? '' : $item['key'] }}')"
    style="--sw-bg: {{ $item['bg'] }}; --sw-img: {{ $item['img'] }}; --sw-bg-dark: {{ $item['bgDark'] }}; --sw-img-dark: {{ $item['imgDark'] }}"
    @class(['swatch', 'swatch-on' => $active === $item['id']]) aria-pressed="{{ $active === $item['id'] ? 'true' : 'false' }}" aria-label="{{ $item['label'] }}">
    <span class="swatch-label">{{ $item['label'] }}</span>
    @if ($active === $item['id'])<span class="swatch-check">{!! icon_svg('bx-check', 'size-4') !!}</span>@endif
</button>
