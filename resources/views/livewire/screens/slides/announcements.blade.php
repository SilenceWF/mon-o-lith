<div class="grid h-full gap-[1.25rem]" style="grid-template-columns: repeat({{ count($data['boards']) }}, minmax(0, 1fr))">
    @foreach ($data['boards'] as $board)
        <article class="glass flex min-h-0 flex-col overflow-hidden !rounded-[1.75rem]">
            <div class="min-h-0 flex-1 bg-surface/60 p-[1rem] [&>svg]:size-full">
                @if ($board['svg']){!! $board['svg'] !!}@endif
            </div>
            <div class="px-[1.5rem] py-[1.1rem]">
                <h3 class="flex items-center gap-2 text-[1.6rem] font-extrabold leading-tight">@if ($board['pinned']){!! icon_svg('bxs-pin', 'size-[1.4rem] text-brand') !!}@endif{{ $board['title'] }}</h3>
                @if ($board['description'])<p class="mt-1 line-clamp-2 text-[1.1rem] text-ink/75">{{ $board['description'] }}</p>@endif
            </div>
        </article>
    @endforeach
</div>
