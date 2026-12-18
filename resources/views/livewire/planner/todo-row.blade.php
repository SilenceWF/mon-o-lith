<li class="glass !rounded-2xl px-4 py-3" wire:key="todo-{{ $todo->id }}">
    @if ($editId === $todo->id)
        <form wire:submit="save" class="space-y-3">
            <div>
                <label class="label" for="et-{{ $todo->id }}">{{ __('planner.todos.title') }}</label>
                <input id="et-{{ $todo->id }}" class="field" wire:model="editTitle" maxlength="160" autocomplete="off">
                @error('editTitle')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="en-{{ $todo->id }}">{{ __('planner.todos.notes') }}</label>
                <textarea id="en-{{ $todo->id }}" class="field !min-h-24 py-2" wire:model="editNotes" maxlength="2000"></textarea>
                @error('editNotes')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="label" for="ed-{{ $todo->id }}">{{ __('planner.todos.due') }}</label>
                    <input id="ed-{{ $todo->id }}" type="date" class="field" wire:model="editDue">
                </div>
                <label class="flex min-h-11 items-center gap-2 text-sm font-bold"><input type="checkbox" class="size-5 accent-brand" wire:model="editImportant">{{ __('planner.todos.important') }}</label>
                <div class="ms-auto flex gap-2">
                    <button class="btn-primary btn-sm">{!! icon_svg('bx-check', 'size-4') !!}{{ __('planner.save') }}</button>
                    <button type="button" class="btn btn-sm" wire:click="cancel">{{ __('planner.cancel') }}</button>
                </div>
            </div>
        </form>
    @else
        <div class="flex items-start gap-3">
            <input type="checkbox" class="mt-1 size-5 shrink-0 accent-brand" @checked($todo->isDone()) wire:click="toggle({{ $todo->id }})" aria-label="{{ __('planner.todos.done_toggle', ['title' => $todo->title]) }}">
            <button type="button" class="min-w-0 flex-1 text-start" wire:click="edit({{ $todo->id }})">
                <span @class(['block font-bold', 'line-through opacity-70' => $todo->isDone()])>
                    @if ($todo->important)<span class="me-1 text-bad" title="{{ __('planner.todos.important') }}">{!! icon_svg('bxs-flag-alt', 'inline size-4') !!}<span class="sr-only">{{ __('planner.todos.important') }}</span></span>@endif{{ $todo->title }}
                </span>
                @if ($todo->due_on || $todo->notes)
                    <span class="mt-0.5 flex flex-wrap items-center gap-x-3 text-sm text-ink/70">
                        @if ($todo->due_on)<span @class(['font-semibold', 'text-bad' => $todo->isOverdue($today)])>{!! icon_svg('bx-calendar', 'inline size-4') !!} {{ long_date($todo->due_on) }}</span>@endif
                        @if ($todo->notes)<span class="truncate">{{ \Illuminate\Support\Str::limit($todo->notes, 90) }}</span>@endif
                    </span>
                @endif
            </button>
            <button type="button" class="icon-btn !size-9 text-bad" wire:click="remove({{ $todo->id }})" wire:confirm="{{ __('planner.todos.delete_confirm') }}" aria-label="{{ __('planner.todos.delete', ['title' => $todo->title]) }}">{!! icon_svg('bx-trash', 'size-5') !!}</button>
        </div>
    @endif
</li>
