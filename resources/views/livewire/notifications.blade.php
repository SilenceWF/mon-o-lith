<div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false" wire:poll.visible.30s>
    <button type="button" class="icon-btn relative" @click="open = !open" :aria-expanded="open" aria-haspopup="true"
        aria-label="{{ __('ui.notifications.title') }}{{ $unread ? ', '.trans_choice('ui.notifications.unread', $unread, ['count' => $unread]) : '' }}">
        {!! icon_svg($unread ? 'bxs-bell-ring' : 'bx-bell', 'size-[18px]') !!}
        @if ($unread)<span class="absolute -end-0.5 -top-0.5 flex min-w-4 items-center justify-center rounded-full bg-bad px-1 text-[10px] font-extrabold leading-4 text-white" aria-hidden="true">{{ $unread > 9 ? '9+' : $unread }}</span>@endif
    </button>
    <div x-show="open" x-cloak x-transition.scale.95.origin.top.right.duration.150ms class="glass-strong absolute end-0 z-50 mt-2 w-80 max-w-[calc(100vw-1.5rem)] !rounded-2xl p-2">
        <div class="flex items-center justify-between px-3 py-2">
            <h2 class="text-sm font-extrabold">{{ __('ui.notifications.title') }}</h2>
            @if ($unread)<button type="button" class="text-sm font-bold underline" wire:click="markAllRead">{{ __('ui.notifications.mark_all') }}</button>@endif
        </div>
        <ul class="max-h-96 overflow-y-auto">
            @forelse ($items as $n)
                <li wire:key="n-{{ $n->id }}">
                    <button type="button" wire:click="open('{{ $n->id }}')" @class(['flex w-full items-start gap-3 rounded-xl px-3 py-2.5 text-start hover:bg-soft/80', 'font-semibold' => $n->read_at === null])>
                        <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $n->read_at ? 'bg-transparent' : 'bg-brand' }}" aria-hidden="true"></span>
                        <span class="min-w-0">
                            <span class="block truncate">{{ $n->data['title'] ?? '' }}</span>
                            @if (! empty($n->data['body']))<span class="block truncate text-sm font-normal text-ink/70">{{ $n->data['body'] }}</span>@endif
                            <span class="block text-xs font-normal text-ink/65">{{ $n->created_at->diffForHumans() }}</span>
                        </span>
                    </button>
                </li>
            @empty
                <li class="px-3 py-6 text-center text-sm text-ink/70">{{ __('ui.notifications.none') }}</li>
            @endforelse
        </ul>
        <a href="{{ route('notifications.settings') }}" wire:navigate class="mt-1 flex min-h-11 items-center gap-2 rounded-xl border-t border-line/70 px-3 text-sm font-bold hover:bg-soft/80">{!! icon_svg('bx-slider', 'size-4') !!}{{ __('notifications.menu') }}</a>
    </div>
</div>
