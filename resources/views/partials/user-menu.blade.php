{{-- The signed-in person: name, roles, sign out. --}}
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <button type="button" @click="open = !open" class="flex min-h-10 items-center gap-2 rounded-xl px-1.5 hover:bg-soft/80" :aria-expanded="open">
        <span class="avatar !size-8 !text-xs" aria-hidden="true">{{ $me->initials() }}</span>
        <span class="sr-only max-w-40 text-sm font-bold xl:not-sr-only xl:inline-block xl:truncate">{{ $me->name }}</span>
    </button>
    <div x-show="open" x-cloak x-transition.scale.95.origin.top.right.duration.150ms class="glass-strong absolute end-0 z-50 mt-2 w-72 !rounded-2xl p-2">
        <div class="px-3 py-2">
            <div class="truncate font-bold">{{ $me->name }}</div>
            <div class="truncate text-sm text-muted">{{ $me->email }}</div>
            @if ($me->job_title)<div class="truncate text-sm text-muted">{{ $me->job_title }}</div>@endif
            <div class="mt-2 flex flex-wrap gap-1">
                @foreach ($me->roles as $role)
                    <span class="tag">{{ $role->label() }}@if ($role->pivot->department_id) · {{ \App\Models\Department::find($role->pivot->department_id)?->label() }}@endif</span>
                @endforeach
            </div>
        </div>
        <div class="flex items-center gap-2 border-y border-line/70 px-3 py-2 sm:hidden">@include('partials.locale')</div>
        {{-- This device: install the Hub like an app, and get notifications on it. Shown only where the browser can do it. --}}
        <div x-data="device" x-show="installable || iosHint || installed || push || needsHome" x-cloak class="border-b border-line/70 px-3 py-2 text-sm">
            <div class="mb-1 text-xs font-extrabold uppercase tracking-wide text-muted">{{ __('ui.device.title') }}</div>
            <button type="button" x-show="installable" @click="install()" class="flex min-h-11 w-full items-center gap-2 rounded-xl px-2 text-start font-semibold hover:bg-soft/80">
                {!! icon_svg('bx-download', 'size-4 shrink-0') !!}<span><span class="block">{{ __('ui.device.install') }}</span><span class="block text-xs font-normal text-muted">{{ __('ui.device.install_hint') }}</span></span>
            </button>
            <p x-show="iosHint" class="flex items-start gap-2 px-2 py-1.5 text-muted">{!! icon_svg('bx-share-alt', 'mt-0.5 size-4 shrink-0') !!}<span>{{ __('ui.device.ios_hint') }}</span></p>
            <p x-show="installed" class="flex items-center gap-2 px-2 py-1.5 text-muted">{!! icon_svg('bx-check-circle', 'size-4 shrink-0') !!}<span>{{ __('ui.device.installed') }}</span></p>
            <button type="button" x-show="push && !blocked" @click="toggle()" :disabled="busy" role="switch" :aria-checked="on" class="flex min-h-11 w-full items-center justify-between gap-3 rounded-xl px-2 text-start font-semibold hover:bg-soft/80">
                <span><span class="block">{{ __('ui.device.notify') }}</span><span class="block text-xs font-normal text-muted" x-text="on ? @js(__('ui.device.notify_on')) : @js(__('ui.device.notify_off'))"></span></span>
                <span class="relative h-6 w-10 shrink-0 rounded-full transition-colors" :class="on ? 'bg-brand' : 'bg-line'" aria-hidden="true"><span class="absolute top-0.5 size-5 rounded-full bg-white shadow transition-all" :class="on ? 'start-[1.125rem]' : 'start-0.5'"></span></span>
            </button>
            <p x-show="push && blocked" class="flex items-start gap-2 px-2 py-1.5 text-muted">{!! icon_svg('bx-bell-off', 'mt-0.5 size-4 shrink-0') !!}<span>{{ __('ui.device.notify_blocked') }}</span></p>
            <p x-show="needsHome" class="flex items-start gap-2 px-2 py-1.5 text-muted">{!! icon_svg('bx-bell', 'mt-0.5 size-4 shrink-0') !!}<span>{{ __('ui.device.notify_ios') }}</span></p>
            <button type="button" x-show="push && on" @click="test()" class="min-h-9 rounded-xl px-2 text-start text-sm font-bold underline">{{ __('ui.device.test') }}</button>
        </div>
        <a href="{{ route('notifications.settings') }}" wire:navigate class="flex min-h-11 items-center gap-2 rounded-xl px-3 font-semibold hover:bg-soft/80">{!! icon_svg('bx-slider', 'size-4') !!}{{ __('notifications.menu') }}</a>
        <a href="{{ route('privacy') }}" wire:navigate class="flex min-h-11 items-center gap-2 rounded-xl px-3 font-semibold hover:bg-soft/80">{!! icon_svg('bx-lock-alt', 'size-4') !!}{{ __('privacy.menu') }}</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="flex min-h-11 w-full items-center gap-2 rounded-xl px-3 text-start font-semibold hover:bg-soft/80">{!! icon_svg('bx-log-out', 'size-4') !!}{{ __('ui.nav.logout') }}</button>
        </form>
    </div>
</div>
