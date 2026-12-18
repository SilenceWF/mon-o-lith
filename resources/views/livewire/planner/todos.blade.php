<div>
    @include('livewire.planner.partials-subnav', ['current' => 'todos'])
    <h1 class="text-3xl sm:text-4xl">{{ __('planner.nav.todos') }}</h1>

    {{-- Add --}}
    <form wire:submit="add" class="glass mt-5 flex flex-wrap items-end gap-3 !rounded-2xl p-4">
        <div class="min-w-0 flex-1 basis-64">
            <label class="label" for="todo-title">{{ __('planner.todos.add') }}</label>
            <input id="todo-title" class="field" wire:model="title" maxlength="160" autocomplete="off" placeholder="{{ __('planner.todos.placeholder') }}" @error('title') aria-invalid="true" aria-describedby="todo-title-err" @enderror>
        </div>
        <div>
            <label class="label" for="todo-due">{{ __('planner.todos.due') }}</label>
            <input id="todo-due" type="date" class="field" wire:model="due">
        </div>
        <label class="flex min-h-11 items-center gap-2 text-sm font-bold"><input type="checkbox" class="size-5 accent-brand" wire:model="important">{{ __('planner.todos.important') }}</label>
        <button class="btn-primary">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('planner.todos.add_button') }}</button>
        @error('title')<p id="todo-title-err" class="w-full text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
        @error('due')<p class="w-full text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
    </form>

    {{-- Groups --}}
    @php
        $groups = [['overdue', $overdue, true], ['today', $todayList, false], ['upcoming', $upcoming, false], ['someday', $someday, false]];
        $any = $overdue->count() + $todayList->count() + $upcoming->count() + $someday->count();
    @endphp
    <div class="mt-6 space-y-7">
        @foreach ($groups as [$key, $list, $bad])
            @if ($list->isNotEmpty())
                <section aria-labelledby="g-{{ $key }}">
                    <h2 id="g-{{ $key }}" @class(['eyebrow mb-2', '!text-bad' => $bad])>{{ __('planner.todos.groups.'.$key) }} · {{ $list->count() }}</h2>
                    <ul class="space-y-2">
                        @foreach ($list as $todo)
                            @include('livewire.planner.todo-row', ['todo' => $todo])
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach

        @if ($any === 0)
            <div class="glass !rounded-2xl p-8 text-center">
                <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-soft text-brand">{!! icon_svg('bx-check-circle', 'size-8') !!}</span>
                <p class="mt-3 text-lg font-extrabold">{{ __('planner.todos.empty') }}</p>
                <p class="text-ink/70">{{ __('planner.todos.empty_hint') }}</p>
            </div>
        @endif

        @if ($doneCount > 0)
            <section aria-labelledby="g-done">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 id="g-done" class="eyebrow">
                        <button type="button" class="inline-flex items-center gap-1 uppercase" wire:click="$toggle('showDone')" aria-expanded="{{ $showDone ? 'true' : 'false' }}">
                            {!! icon_svg($showDone ? 'bx-chevron-down' : 'bx-chevron-right', 'size-4') !!}{{ __('planner.todos.groups.done') }} · {{ $doneCount }}
                        </button>
                    </h2>
                    @if ($showDone)
                        <button type="button" class="btn-ghost btn-sm !text-bad" wire:click="clearDone" wire:confirm="{{ __('planner.todos.clear_confirm') }}">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('planner.todos.clear_done') }}</button>
                    @endif
                </div>
                @if ($showDone)
                    <ul class="mt-2 space-y-2">
                        @foreach ($done as $todo)
                            @include('livewire.planner.todo-row', ['todo' => $todo])
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif
    </div>
</div>
