@props(['color' => '#64748B'])
{{-- A small tag with a coloured dot: roles, departments. --}}
<span {{ $attributes->merge(['class' => 'tag gap-1.5']) }}><i class="size-2 shrink-0 rounded-full" style="background: {{ $color }}"></i>{{ $slot }}</span>
