@php($n = count($data['rows']))
<div class="grid h-full content-center gap-[1.25rem]" style="grid-template-columns: repeat({{ min(max($n, 1), 4) }}, minmax(0, 1fr)); grid-auto-rows: minmax(0, 14rem)">
    @foreach ($data['rows'] as $row)
        <article class="glass flex items-center gap-[1.5rem] !rounded-[1.75rem] p-[1.75rem]">
            <span class="text-brand">{!! icon_svg($row['icon'], 'size-[4rem] shrink-0') !!}</span>
            <div class="min-w-0">
                <h3 class="line-clamp-2 text-[2rem] font-extrabold leading-tight">{{ $row['name'] }}</h3>
                <p @class(['mt-1 text-[1.7rem] font-extrabold', 'text-ok' => $row['free'] > 0, 'text-bad' => $row['free'] === 0])>{{ __('assets.free_of', ['free' => $row['free'], 'total' => $row['total']]) }}</p>
            </div>
        </article>
    @endforeach
</div>
