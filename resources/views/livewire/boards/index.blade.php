<div data-live wire:poll.visible.{{ live_poll() }}s>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl sm:text-4xl">{{ __('boards.title') }}</h1>
            <p class="mt-1 text-ink/75">{{ __('boards.intro') }}</p>
        </div>
        @if ($canCreate)
            <button type="button" class="btn-primary" wire:click="openCreate">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('boards.new') }}</button>
        @endif
    </div>

    {{-- Which boards --}}
    <div class="mt-5 flex flex-wrap items-end gap-3">
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('boards.title') }}">
            @foreach (['mine' => 'bx-user', 'departments' => 'bx-group', 'everyone' => 'bx-news', 'archived' => 'bx-archive'] as $key => $icon)
                <button type="button" wire:click="setTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}" @class(['chip', '!border-brand !bg-brand !text-on-brand' => $tab === $key])>{!! icon_svg($icon, 'size-4') !!}{{ __('boards.tabs.'.$key) }}</button>
            @endforeach
        </nav>
        <div class="min-w-0 flex-1 basis-56 sm:max-w-sm sm:ms-auto">
            <label class="label sr-only" for="bd-q">{{ __('boards.search') }}</label>
            <input id="bd-q" type="search" class="field" wire:model.live.debounce.250ms="q" autocomplete="off" placeholder="{{ __('boards.search') }}">
        </div>
    </div>

    @if ($boards->isEmpty())
        <div class="glass mt-6 !rounded-2xl p-8 text-center">
            <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-soft text-brand">{!! icon_svg('bx-customize', 'size-8') !!}</span>
            <p class="mt-3 text-lg font-extrabold">{{ trim($q) !== '' ? __('boards.no_match') : __('boards.empty.'.$tab) }}</p>
            @if (trim($q) === '')<p class="text-ink/70">{{ __('boards.empty_hint.'.$tab) }}</p>@endif
        </div>
    @else
        <ul class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($boards as $board)
                @php
                    $svg = $previews->svg($board);
                    $admin = $access->canAdminister(auth()->user(), $board);
                    $unread = $board->rev > (int) ($reads[$board->id] ?? 0) && $board->owner_id !== auth()->id() && $board->rev > 0;
                @endphp
                <li class="glass group relative flex flex-col !rounded-2xl p-3 transition hover:-translate-y-0.5" wire:key="board-{{ $board->id }}">
                    <div class="flex h-36 items-center justify-center overflow-hidden rounded-xl bg-soft/70 [&>svg]:size-full" aria-hidden="true">
                        @if ($svg !== ''){!! $svg !!}@else<span class="text-muted">{!! icon_svg('bx-customize', 'size-10') !!}</span>@endif
                    </div>
                    <div class="mt-3 flex items-start gap-2 px-1">
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-lg font-extrabold">
                                <a href="{{ route('boards.show', $board) }}" wire:navigate class="after:absolute after:inset-0 after:rounded-2xl focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-brand">{{ $board->title }}</a>
                            </h2>
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink/75">
                                <span class="inline-flex items-center gap-1 font-semibold">
                                    {!! icon_svg(['personal' => 'bx-user', 'department' => 'bx-group', 'everyone' => 'bx-news'][$board->scope], 'size-4') !!}
                                    {{ $board->scope === 'department' ? ($board->department?->label() ?? __('boards.scopes.department')) : __('boards.scopes.'.$board->scope) }}
                                </span>
                                @if ($board->owner)<span>· {{ $board->owner->name }}</span>@endif
                                <span>· {{ local_dt($board->updated_at, 'd/m H:i') }}</span>
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1.5">
                            @if ($board->pinned)<span class="tag" title="{{ __('boards.pinned') }}">{!! icon_svg('bxs-pin', 'size-3.5') !!}<span class="sr-only">{{ __('boards.pinned') }}</span></span>@endif
                            @if ($unread)<span class="tag !bg-brand !text-on-brand">{{ __('boards.updated') }}</span>@endif
                            @if ($board->isArchived())<span class="tag">{{ __('boards.archived') }}</span>@endif
                        </div>
                    </div>
                    @if ($board->description)<p class="mt-1 line-clamp-2 px-1 text-sm text-ink/80">{{ $board->description }}</p>@endif

                    <div class="relative z-10 mt-3 flex flex-wrap gap-1 border-t border-line/70 px-1 pt-2">
                        @if ($canCreate)
                            <button type="button" class="btn-ghost btn-sm" wire:click="duplicate({{ $board->id }})" wire:loading.attr="disabled" wire:target="duplicate({{ $board->id }})">{!! icon_svg('bx-copy', 'size-4') !!}{{ __('boards.duplicate') }}</button>
                        @endif
                        @if ($board->scope === 'everyone' && $admin && $canPublish)
                            <button type="button" class="btn-ghost btn-sm" wire:click="togglePin({{ $board->id }})">{!! icon_svg($board->pinned ? 'bxs-pin' : 'bx-pin', 'size-4') !!}{{ $board->pinned ? __('boards.unpin') : __('boards.pin') }}</button>
                        @endif
                        @if ($admin)
                            @if ($board->isArchived())
                                <button type="button" class="btn-ghost btn-sm" wire:click="archive({{ $board->id }}, false)">{!! icon_svg('bx-archive-out', 'size-4') !!}{{ __('boards.restore') }}</button>
                            @else
                                <button type="button" class="btn-ghost btn-sm" wire:click="archive({{ $board->id }})">{!! icon_svg('bx-archive-in', 'size-4') !!}{{ __('boards.archive') }}</button>
                            @endif
                            <button type="button" class="btn-ghost btn-sm !text-bad ms-auto" wire:click="askDelete({{ $board->id }})" aria-label="{{ __('boards.delete_named', ['title' => $board->title]) }}">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('boards.delete') }}</button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($total > $boards->count())
            <div class="mt-5 text-center"><button type="button" class="btn" wire:click="more">{{ __('boards.more', ['count' => $total - $boards->count()]) }}</button></div>
        @endif
    @endif

    {{-- New board --}}
    @if ($creating)
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="nb-title" @keydown.escape.window="$wire.set('creating', false)">
            <div class="absolute inset-0 bg-black/45" wire:click="$set('creating', false)"></div>
            <form wire:submit="create" class="glass-strong sheet-in relative max-h-[92dvh] w-full max-w-2xl !rounded-3xl flex flex-col" x-data x-trap.noscroll="true">
                <div class="min-h-0 space-y-5 overflow-y-auto p-6 rounded-3xl">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="nb-title" class="text-2xl">{{ __('boards.new') }}</h2>
                    <button type="button" class="icon-btn -me-2 -mt-1" wire:click="$set('creating', false)" aria-label="{{ __('boards.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
                </div>

                <div>
                    <label class="label" for="nb-name">{{ __('boards.fields.title') }}</label>
                    <input id="nb-name" class="field" wire:model="cTitle" maxlength="120" autocomplete="off" autofocus placeholder="{{ __('boards.fields.title_hint') }}" @error('cTitle') aria-invalid="true" aria-describedby="nb-name-err" @enderror>
                    @error('cTitle')<p id="nb-name-err" class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                </div>

                <fieldset>
                    <legend class="label">{{ __('boards.fields.who') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @php
                            $scopes = ['personal' => true, 'department' => $departments->isNotEmpty(), 'everyone' => $canPublish];
                        @endphp
                        @foreach ($scopes as $key => $allowed)
                            <label @class(['flex cursor-pointer items-start gap-3 rounded-2xl border p-3 transition', 'border-brand bg-brand-soft' => $cScope === $key, 'border-line' => $cScope !== $key, 'cursor-not-allowed opacity-50' => ! $allowed])>
                                <input type="radio" class="mt-1 size-4 accent-brand" wire:model.live="cScope" value="{{ $key }}" @disabled(! $allowed)>
                                <span class="min-w-0"><span class="flex items-center gap-1.5 font-extrabold">{!! icon_svg(['personal' => 'bx-user', 'department' => 'bx-group', 'everyone' => 'bx-news'][$key], 'size-4') !!}{{ __('boards.scopes.'.$key) }}</span>
                                    <span class="block text-sm text-ink/75">{{ $allowed ? __('boards.scope_hint.'.$key) : __('boards.scope_locked.'.$key) }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    @error('cScope')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                </fieldset>

                @if ($cScope === 'department')
                    <div>
                        <label class="label" for="nb-dep">{{ __('boards.fields.department') }}</label>
                        <select id="nb-dep" class="field" wire:model="cDepartment">@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach</select>
                    </div>
                @endif
                @if ($cScope !== 'personal')
                    <label class="flex items-start gap-3 text-sm font-bold"><input type="checkbox" class="mt-0.5 size-5 accent-brand" wire:model="cEdit"><span>{{ __('boards.fields.members_edit') }}<span class="hint">{{ $cScope === 'everyone' ? __('boards.fields.members_edit_everyone') : __('boards.fields.members_edit_department') }}</span></span></label>
                @endif

                <fieldset>
                    <legend class="label">{{ __('boards.fields.template') }}</legend>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($templates as $key)
                            <label @class(['flex cursor-pointer flex-col items-center gap-1.5 rounded-2xl border p-3 text-center transition', 'border-brand bg-brand-soft' => $cTemplate === $key, 'border-line' => $cTemplate !== $key])>
                                <input type="radio" class="sr-only" wire:model.live="cTemplate" value="{{ $key }}">
                                <span class="text-brand">{!! icon_svg($icons[$key], 'size-7') !!}</span>
                                <span class="text-sm font-extrabold">{{ __('boards.templates.'.$key.'.name') }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="hint">{{ __('boards.templates.'.$cTemplate.'.about') }}</p>
                </fieldset>

                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn" wire:click="$set('creating', false)">{{ __('boards.cancel') }}</button>
                    <button class="btn-primary" wire:loading.attr="disabled" wire:target="create">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('boards.create') }}</button>
                </div>
                </div>
            </form>
        </div>
    @endif

    {{-- Delete --}}
    @if ($confirmDeleteId)
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="alertdialog" aria-modal="true" aria-labelledby="dl-title" aria-describedby="dl-text" @keydown.escape.window="$wire.cancelDelete()">
            <div class="absolute inset-0 bg-black/45" wire:click="cancelDelete"></div>
            <div class="glass-strong sheet-in relative w-full max-w-md space-y-4 !rounded-3xl p-6" x-data x-trap.noscroll="true">
                <h2 id="dl-title" class="text-2xl">{{ __('boards.delete_title') }}</h2>
                <p id="dl-text" class="text-ink/80">{{ __('boards.delete_text') }}</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn" wire:click="cancelDelete" autofocus>{{ __('boards.cancel') }}</button>
                    <button type="button" class="btn-danger" wire:click="delete">{!! icon_svg('bx-trash', 'size-5') !!}{{ __('boards.delete') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
