@php($n = count($data['visitors']))
<div class="flex h-full flex-col justify-center gap-[1.5rem]">
    <p class="text-center text-[2.4rem] font-extrabold">{{ __('screens.welcome') }}</p>
    <div class="grid content-center gap-[1.25rem]" style="grid-template-columns: repeat({{ $n <= 2 ? $n : ($n <= 4 ? 2 : 3) }}, minmax(0, 1fr))">
        @foreach ($data['visitors'] as $v)
            <article class="glass flex items-center gap-[1.5rem] !rounded-[1.75rem] p-[1.75rem]">
                <span class="avatar !size-[4.5rem] !rounded-[1.25rem] !text-[1.8rem]" aria-hidden="true">{{ mb_strtoupper(mb_substr($v['name'], 0, 1)) }}</span>
                <div class="min-w-0">
                    <h3 class="line-clamp-2 text-[2.2rem] font-extrabold leading-tight">{{ $v['name'] }}</h3>
                    @if ($v['company'])<p class="mt-1 line-clamp-1 text-[1.4rem] font-semibold text-ink/70">{{ $v['company'] }}</p>@endif
                    <p class="mt-1 text-[1.15rem] font-semibold text-ink/60">{{ $v['here'] ? __('screens.visitor_here') : ($v['time'] ? __('screens.visitor_at', ['time' => $v['time']]) : __('screens.visitor_today')) }}</p>
                </div>
            </article>
        @endforeach
    </div>
</div>
