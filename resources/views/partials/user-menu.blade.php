{{-- The signed-in person: name, roles, sign out. --}}
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <button type="button" @click="open = !open" class="flex min-h-10 items-center gap-2 rounded-xl px-1.5 hover:bg-soft/80" :aria-expanded="open">
        <span class="avatar !size-8 !text-xs" aria-hidden="true">{{ $me->initials() }}</span>
        <span class="sr-only max-w-40 truncate text-sm font-bold lg:not-sr-only lg:inline">{{ $me->name }}</span>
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
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="flex min-h-11 w-full items-center gap-2 rounded-xl px-3 text-start font-semibold hover:bg-soft/80">{!! icon_svg('bx-log-out', 'size-4') !!}{{ __('ui.nav.logout') }}</button>
        </form>
    </div>
</div>
