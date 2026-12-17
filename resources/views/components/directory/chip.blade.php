@props(['on' => false])
{{-- A toggle chip. The "on" colours are forced (important) because the translucent background of the base `chip`
     otherwise wins over `chip-on`. --}}
<button type="button" {{ $attributes->class(['chip', 'bg-header! text-white! border-header! dark:bg-brand! dark:text-on-brand! dark:border-brand!' => $on]) }}>{{ $slot }}</button>
