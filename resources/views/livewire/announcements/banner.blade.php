<div wire:poll.visible.60s>
    @foreach ($shown as $a)
        @php($url = \App\Models\Announcement::safeUrl($a->link_url))
        <section wire:key="an-{{ $a->id }}" @class(['glass mb-3 flex flex-wrap items-start gap-3 !rounded-2xl px-4 py-3', '!border-warn' => $a->level === 'warning', '!border-bad' => $a->level === 'urgent'])
            role="{{ $a->level === 'urgent' ? 'alert' : 'status' }}" aria-label="{{ __('announcements.levels.'.$a->level) }}">
            <span @class(['mt-0.5 shrink-0', 'text-brand' => $a->level === 'info', 'text-warn' => $a->level === 'warning', 'text-bad' => $a->level === 'urgent'])>{!! icon_svg($a->level === 'info' ? 'bx-info-circle' : 'bx-error', 'size-6') !!}</span>
            <div class="min-w-0 flex-1 basis-60">
                <p class="font-extrabold">{{ $a->heading() }}</p>
                @if ($a->text() !== '')<p class="mt-0.5 whitespace-pre-line text-ink/85">{{ $a->text() }}</p>@endif
            </div>
            <div class="flex shrink-0 items-center gap-1">
                @if ($url)<a class="btn btn-sm" href="{{ $url }}" @if (str_starts_with($url, 'http')) target="_blank" rel="noopener noreferrer" @else wire:navigate @endif>{{ __('announcements.open') }}</a>@endif
                @if ($a->dismissible)<button type="button" class="icon-btn" wire:click="dismiss({{ $a->id }})" aria-label="{{ __('announcements.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>@endif
            </div>
        </section>
    @endforeach
    @if ($more > 0)<p class="mb-3 text-sm font-semibold text-ink/70">{{ trans_choice('announcements.more', $more, ['count' => $more]) }}</p>@endif
</div>
