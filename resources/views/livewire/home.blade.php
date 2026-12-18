<div>
    <section class="pb-2">
        <p class="eyebrow !text-ink/70">{{ now(setting('timezone', config('app.timezone')))->locale(app()->getLocale())->isoFormat('dddd D MMMM') }}</p>
        <h1 class="mt-1 text-3xl sm:text-5xl">
            @if ($user)
                {{ __('ui.home.greeting.'.$part, ['name' => \Illuminate\Support\Str::of($user->name)->explode(' ')->first()]) }}
            @else
                {{ __('ui.home.welcome', ['name' => setting('company.hub_name') ? loc(setting('company.hub_name')) : setting('company.name', config('app.product'))]) }}
            @endif
        </h1>
        <p class="mt-2 max-w-xl text-ink/80">{{ $user ? __('ui.home.lead') : __('ui.home.lead_guest') }}</p>
    </section>

    @foreach ($widgets as $widget)
        <div class="mt-6">@livewire($widget)</div>
    @endforeach

    <section class="mt-8" aria-label="{{ __('ui.home.apps') }}">
        <h2 class="eyebrow mb-3 !text-ink/70">{{ __('ui.home.apps') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($tiles as $tile)
                @php($href = $tile->href())
                @php($color = $tile->color ?: setting('branding.colors.light.primary', '#F08A24'))
                @if ($tile->kind === 'soon')
                    <div class="tile-soon" aria-disabled="true">
                        <span class="flex size-12 items-center justify-center rounded-2xl" style="background: {{ $color }}; color: {{ contrast_color($color) }}">{!! icon_svg($tile->icon, 'size-6') !!}</span>
                        <div>
                            <div class="flex items-center gap-2 text-lg font-extrabold">{{ $tile->label() }}<span class="tag">{{ __('ui.home.soon') }}</span></div>
                            <p class="mt-0.5 text-sm text-ink/70">{{ $tile->blurb() }}</p>
                        </div>
                    </div>
                @else
                    <a href="{{ $href }}" x-glint class="tile group"
                        @if ($tile->isInternal() || $tile->open_in === 'self') wire:navigate @else target="_blank" rel="noopener noreferrer" @endif>
                        <div class="flex items-start justify-between">
                            <span class="flex size-12 items-center justify-center rounded-2xl shadow-md" style="background: {{ $color }}; color: {{ contrast_color($color) }}">{!! icon_svg($tile->icon, 'size-6') !!}</span>
                            @unless ($tile->isInternal() || $tile->open_in === 'self')
                                <span class="text-ink/50 transition group-hover:text-ink">{!! icon_svg('bx-link-external', 'size-5') !!}</span>
                            @endunless
                        </div>
                        <div>
                            <div class="text-lg font-extrabold">{{ $tile->label() }}</div>
                            @if ($tile->blurb())<p class="mt-0.5 text-sm text-ink/70">{{ $tile->blurb() }}</p>@endif
                        </div>
                    </a>
                @endif
            @endforeach
        </div>

        @if ($hiddenTiles > 0)
            <div class="glass mt-4 flex flex-wrap items-center justify-between gap-3 !rounded-2xl px-5 py-4">
                <p class="font-semibold">{{ trans_choice('ui.home.more_after_sign_in', $hiddenTiles, ['count' => $hiddenTiles]) }}</p>
                <button type="button" class="btn-primary btn-sm" @click="$dispatch('hub:signin')">{{ __('ui.auth.sign_in') }}</button>
            </div>
        @endif
    </section>
</div>
