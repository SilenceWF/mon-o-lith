<div wire:poll.{{ $refresh ?? 30 }}s>
    @if (! $screen)
        <div class="glass-strong mx-auto mt-[20vh] max-w-xl p-10 text-center">
            <span class="avatar mx-auto !size-14">{!! icon_svg('bx-unlink', 'size-7') !!}</span>
            <h1 class="mt-4 text-3xl">{{ __('screens.invalid') }}</h1>
            <p class="mt-2 text-ink/75">{{ __('screens.invalid_lead') }}</p>
        </div>
    @else
        @php($locale = app()->getLocale() === 'el' ? 'el-GR' : 'en-GB')
        <div x-data="signage" data-seconds="{{ $screen->seconds }}" class="flex h-[calc(100dvh-3rem)] flex-col gap-[1.25rem]">
            <header class="flex items-center justify-between gap-6">
                <div class="flex min-w-0 items-center gap-4">
                    @include('partials.logo', ['size' => 'h-[3rem]'])
                    <div class="min-w-0">
                        <p class="eyebrow !text-ink/70">{{ $screen->name }}</p>
                        <h1 class="truncate text-[1.6rem] font-extrabold leading-tight" x-text="@js(['rooms_now' => __('screens.slides.rooms_now'), 'rooms_today' => __('screens.slides.rooms_today'), 'announcements' => __('screens.slides.announcements'), 'equipment' => __('screens.slides.equipment'), 'visitors' => __('screens.slides.visitors')])[$root.querySelectorAll('[data-slide]')[i]?.dataset.slide] || @js(__('screens.title'))"></h1>
                    </div>
                </div>
                <div class="text-end" x-data="{ now: new Date() }" x-init="setInterval(() => now = new Date(), 1000)">
                    <div class="text-[3.2rem] font-extrabold leading-none tabular-nums" x-text="now.toLocaleTimeString('{{ $locale }}', { hour: '2-digit', minute: '2-digit', timeZone: @js($tz) })">--:--</div>
                    <div class="mt-1 text-[1.1rem] font-semibold text-ink/70" x-text="now.toLocaleDateString('{{ $locale }}', { weekday: 'long', day: 'numeric', month: 'long', timeZone: @js($tz) })"></div>
                </div>
            </header>

            <div class="relative min-h-0 flex-1">
                @forelse ($slides as $n => $slide)
                    <section data-slide="{{ $slide['key'] }}" x-show="i === {{ $n }}" @if ($n > 0) x-cloak @endif x-transition.opacity.duration.500ms class="absolute inset-0" wire:key="slide-{{ $slide['key'] }}" aria-label="{{ __('screens.slides.'.$slide['key']) }}">
                        @include('livewire.screens.slides.'.$slide['key'], ['data' => $slide['data']])
                    </section>
                @empty
                    <div class="glass-strong mx-auto mt-[12vh] max-w-xl p-10 text-center">
                        <h2 class="text-3xl">{{ __('screens.empty') }}</h2>
                        <p class="mt-2 text-ink/75">{{ __('screens.empty_lead') }}</p>
                    </div>
                @endforelse
            </div>

            <footer class="flex items-center justify-between gap-4 text-[0.95rem] font-semibold text-ink/65">
                <div class="flex items-center gap-2" aria-hidden="true">
                    @foreach ($slides as $n => $slide)
                        <span class="h-2 rounded-full bg-ink/25 transition-all duration-500" :class="i === {{ $n }} ? 'w-10 !bg-brand' : 'w-2'"></span>
                    @endforeach
                </div>
                <span>{{ __('screens.updated', ['time' => $updated]) }}</span>
            </footer>
        </div>
    @endif
</div>
