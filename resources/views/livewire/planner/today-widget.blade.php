<section class="glass !rounded-3xl p-5" wire:poll.visible.60s aria-label="{{ __('planner.widget.title') }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 text-lg font-extrabold">{!! icon_svg('bx-check-square', 'size-5') !!}{{ __('planner.widget.title') }}</h2>
        <a href="{{ route('planner.todos') }}" wire:navigate class="btn-ghost btn-sm">{{ __('planner.widget.open') }}{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</a>
    </div>
    @if ($todos->isEmpty() && $reminders->isEmpty())
        <p class="mt-3 text-ink/70">{{ __('planner.widget.nothing') }}</p>
    @else
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
            @foreach ($todos as $todo)
                <li class="flex items-center gap-3 rounded-xl bg-soft/70 px-3 py-2" wire:key="tw-{{ $todo->id }}">
                    <span class="text-brand">{!! icon_svg('bx-check-square', 'size-5') !!}</span>
                    <div class="min-w-0"><p class="truncate font-bold">{{ $todo->title }}</p>
                        <p @class(['text-sm', 'font-semibold text-bad' => $todo->isOverdue($today), 'text-ink/70' => ! $todo->isOverdue($today)])>{{ $todo->isOverdue($today) ? __('planner.todos.groups.overdue') : __('planner.todos.groups.today') }}</p></div>
                </li>
            @endforeach
            @foreach ($reminders as $r)
                <li class="flex items-center gap-3 rounded-xl bg-soft/70 px-3 py-2" wire:key="rw-{{ $r->id }}">
                    <span class="text-brand">{!! icon_svg('bx-bell', 'size-5') !!}</span>
                    <div class="min-w-0"><p class="truncate font-bold">{{ $r->title }}</p><p class="text-sm text-ink/70">{{ local_dt($r->remind_at, 'H:i') }}</p></div>
                </li>
            @endforeach
        </ul>
        @if ($todoCount > $todos->count())<p class="mt-2 text-sm text-ink/70">{{ __('planner.widget.more', ['count' => $todoCount - $todos->count()]) }}</p>@endif
    @endif
</section>
