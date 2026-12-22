<div class="board-page">
    {{-- Page header --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('boards.index') }}" wire:navigate class="btn-ghost btn-sm -ms-3">{!! icon_svg('bx-chevron-left', 'size-4') !!}{{ __('boards.title') }}</a>
            <h1 class="flex flex-wrap items-center gap-x-3 gap-y-1 text-2xl sm:text-3xl max-sm:!text-xl">
                <span class="break-words">{{ $board->title }}</span>
                @if ($board->isArchived())<span class="tag text-sm">{{ __('boards.archived') }}</span>@endif
                @if ($board->pinned)<span class="tag text-sm">{!! icon_svg('bxs-pin', 'size-3.5') !!}{{ __('boards.pinned') }}</span>@endif
            </h1>
            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink/75">
                <span class="inline-flex items-center gap-1 font-semibold">
                    {!! icon_svg(['personal' => 'bx-user', 'department' => 'bx-group', 'everyone' => 'bx-news'][$board->scope], 'size-4') !!}
                    {{ $board->scope === 'department' ? ($board->department?->label() ?? __('boards.scopes.department')) : __('boards.scopes.'.$board->scope) }}
                </span>
                @if ($owner)<span>· {{ __('boards.by', ['name' => $owner->name]) }}</span>@endif
                @if (! $canEdit)<span>· {{ $board->isArchived() ? __('boards.archived_note') : __('boards.view_only') }}</span>@endif
            </p>
            @if ($board->description)<p class="mt-1 max-w-3xl text-ink/80">{{ $board->description }}</p>@endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canAdmin)
                <button type="button" class="btn btn-sm" wire:click="startRename">{!! icon_svg('bx-edit-alt', 'size-4') !!}<span class="max-sm:sr-only">{{ __('boards.rename') }}</span></button>
                <button type="button" class="btn btn-sm" wire:click="openShare">{!! icon_svg('bx-share-alt', 'size-4') !!}<span class=\"max-sm:sr-only\">{{ __('boards.share') }}</span></button>
            @endif
            @if ($canCreate)<button type="button" class="btn btn-sm" wire:click="duplicate" wire:loading.attr="disabled" wire:target="duplicate">{!! icon_svg('bx-copy', 'size-4') !!}<span class=\"max-sm:sr-only\">{{ __('boards.duplicate') }}</span></button>@endif
            @if ($canAdmin)
                @if ($board->isArchived())
                    <button type="button" class="btn btn-sm" wire:click="archive(false)">{!! icon_svg('bx-archive-out', 'size-4') !!}<span class=\"max-sm:sr-only\">{{ __('boards.restore') }}</span></button>
                @else
                    <button type="button" class="btn btn-sm" wire:click="archive">{!! icon_svg('bx-archive-in', 'size-4') !!}<span class=\"max-sm:sr-only\">{{ __('boards.archive') }}</span></button>
                @endif
                <button type="button" class="btn-danger btn-sm" wire:click="$set('confirmDelete', true)">{!! icon_svg('bx-trash', 'size-4') !!}<span class=\"max-sm:sr-only\">{{ __('boards.delete') }}</span></button>
            @endif
        </div>
    </div>

    {{-- The canvas: everything inside is the browser's (Livewire leaves it alone) --}}
    <div wire:ignore class="mt-4">
        @include('livewire.boards.stage', ['board' => $board, 'elements' => $elements, 'canEdit' => $canEdit])
    </div>

    {{-- Rename --}}
    @if ($renaming)
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="rn-title" @keydown.escape.window="$wire.set('renaming', false)">
            <div class="absolute inset-0 bg-black/45" wire:click="$set('renaming', false)"></div>
            <form wire:submit="saveRename" class="glass-strong sheet-in relative w-full max-w-lg space-y-4 !rounded-3xl p-6" x-data x-trap.noscroll="true">
                <h2 id="rn-title" class="text-2xl">{{ __('boards.rename') }}</h2>
                <div>
                    <label class="label" for="rn-name">{{ __('boards.fields.title') }}</label>
                    <input id="rn-name" class="field" wire:model="rTitle" maxlength="120" autocomplete="off" autofocus @error('rTitle') aria-invalid="true" @enderror>
                    @error('rTitle')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="rn-desc">{{ __('boards.fields.description') }}</label>
                    <textarea id="rn-desc" class="field !min-h-24 py-2" rows="3" maxlength="280" wire:model="rDescription"></textarea>
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn" wire:click="$set('renaming', false)">{{ __('boards.cancel') }}</button>
                    <button class="btn-primary">{{ __('boards.save') }}</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Share --}}
    @if ($sharing)
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="sh-title" @keydown.escape.window="$wire.set('sharing', false)">
            <div class="absolute inset-0 bg-black/45" wire:click="$set('sharing', false)"></div>
            <div class="glass-strong sheet-in relative max-h-[92dvh] w-full max-w-xl !rounded-3xl flex flex-col" x-data x-trap.noscroll="true">
                <div class="min-h-0 space-y-5 overflow-y-auto p-6 rounded-3xl">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="sh-title" class="text-2xl">{{ __('boards.share') }}</h2>
                    <button type="button" class="icon-btn -me-2 -mt-1" wire:click="$set('sharing', false)" aria-label="{{ __('boards.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
                </div>

                <form wire:submit="saveAudience" class="space-y-3">
                    <fieldset>
                        <legend class="label">{{ __('boards.fields.who') }}</legend>
                        <div class="grid gap-2">
                            @foreach (['personal' => true, 'department' => $departments->isNotEmpty(), 'everyone' => $canPublish] as $key => $allowed)
                                <label @class(['flex cursor-pointer items-start gap-3 rounded-2xl border p-3 transition', 'border-brand bg-brand-soft' => $sScope === $key, 'border-line' => $sScope !== $key, 'cursor-not-allowed opacity-50' => ! $allowed && $board->scope !== $key])>
                                    <input type="radio" class="mt-1 size-4 accent-brand" wire:model.live="sScope" value="{{ $key }}" @disabled(! $allowed && $board->scope !== $key)>
                                    <span class="min-w-0"><span class="flex items-center gap-1.5 font-extrabold">{!! icon_svg(['personal' => 'bx-user', 'department' => 'bx-group', 'everyone' => 'bx-news'][$key], 'size-4') !!}{{ __('boards.scopes.'.$key) }}</span>
                                        <span class="block text-sm text-ink/75">{{ __('boards.scope_hint.'.$key) }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        @error('sScope')<p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
                    </fieldset>
                    @if ($sScope === 'department')
                        <div>
                            <label class="label" for="sh-dep">{{ __('boards.fields.department') }}</label>
                            <select id="sh-dep" class="field" wire:model="sDepartment">@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach</select>
                        </div>
                    @endif
                    @if ($sScope !== 'personal')
                        <label class="flex items-start gap-3 text-sm font-bold"><input type="checkbox" class="mt-0.5 size-5 accent-brand" wire:model="sEdit"><span>{{ __('boards.fields.members_edit') }}<span class="hint">{{ $sScope === 'everyone' ? __('boards.fields.members_edit_everyone') : __('boards.fields.members_edit_department') }}</span></span></label>
                    @endif
                    <div class="flex justify-end"><button class="btn-primary btn-sm">{{ __('boards.save') }}</button></div>
                </form>

                <section aria-labelledby="sh-people" class="border-t border-line/70 pt-4">
                    <h3 id="sh-people" class="eyebrow mb-2">{{ __('boards.people') }}</h3>
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="min-w-0 flex-1 basis-48">
                            <label class="label sr-only" for="sh-q">{{ __('boards.add_person') }}</label>
                            <input id="sh-q" type="search" class="field" wire:model.live.debounce.250ms="sSearch" autocomplete="off" placeholder="{{ __('boards.add_person') }}">
                        </div>
                        <div>
                            <label class="label sr-only" for="sh-role">{{ __('boards.role') }}</label>
                            <select id="sh-role" class="field" wire:model="sRole"><option value="edit">{{ __('boards.roles.edit') }}</option><option value="view">{{ __('boards.roles.view') }}</option></select>
                        </div>
                    </div>
                    @if ($matches->isNotEmpty())
                        <ul class="mt-2 space-y-1" aria-label="{{ __('boards.add_person') }}">
                            @foreach ($matches as $u)
                                <li><button type="button" class="flex w-full items-center gap-3 rounded-xl px-2 py-1.5 text-start transition hover:bg-soft/80" wire:click="addMember({{ $u->id }})" wire:key="m-{{ $u->id }}">
                                    <span class="avatar !size-8 !text-xs" aria-hidden="true">{{ $u->initials() }}</span>
                                    <span class="min-w-0"><span class="block truncate font-bold">{{ $u->name }}</span><span class="block truncate text-sm text-ink/70">{{ $u->email }}</span></span>
                                    {!! icon_svg('bx-plus', 'size-5 ms-auto text-brand') !!}
                                </button></li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($sSearch)) >= 2)
                        <p class="mt-2 text-sm text-ink/70">{{ __('boards.no_people') }}</p>
                    @endif

                    <ul class="mt-3 space-y-1">
                        @if ($owner)
                            <li class="flex items-center gap-3 rounded-xl px-2 py-1.5">
                                <span class="avatar !size-8 !text-xs" aria-hidden="true">{{ $owner->initials() }}</span>
                                <span class="min-w-0 flex-1 truncate font-bold">{{ $owner->name }}</span>
                                <span class="tag">{{ __('boards.roles.owner') }}</span>
                            </li>
                        @endif
                        @forelse ($members as $m)
                            <li class="flex items-center gap-3 rounded-xl px-2 py-1.5" wire:key="mem-{{ $m->user_id }}">
                                <span class="avatar !size-8 !text-xs" aria-hidden="true">{{ $m->user?->initials() }}</span>
                                <span class="min-w-0 flex-1 truncate font-bold">{{ $m->user?->name }}</span>
                                <select class="field !min-h-9 !w-auto !py-0 text-sm" wire:change="setRole({{ $m->user_id }}, $event.target.value)" aria-label="{{ __('boards.role_of', ['name' => $m->user?->name]) }}">
                                    <option value="edit" @selected($m->role === 'edit')>{{ __('boards.roles.edit') }}</option><option value="view" @selected($m->role === 'view')>{{ __('boards.roles.view') }}</option>
                                </select>
                                <button type="button" class="icon-btn !size-9" wire:click="removeMember({{ $m->user_id }})" aria-label="{{ __('boards.remove_person', ['name' => $m->user?->name]) }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
                            </li>
                        @empty
                            <li class="px-2 text-sm text-ink/70">{{ __('boards.nobody_else') }}</li>
                        @endforelse
                    </ul>
                </section>
                </div>
            </div>
        </div>
    @endif

    {{-- Delete --}}
    @if ($confirmDelete)
        <div class="fixed inset-0 z-[55] flex items-end justify-center p-3 sm:items-center" role="alertdialog" aria-modal="true" aria-labelledby="bd-title" aria-describedby="bd-text" @keydown.escape.window="$wire.set('confirmDelete', false)">
            <div class="absolute inset-0 bg-black/45" wire:click="$set('confirmDelete', false)"></div>
            <div class="glass-strong sheet-in relative w-full max-w-md space-y-4 !rounded-3xl p-6" x-data x-trap.noscroll="true">
                <h2 id="bd-title" class="text-2xl">{{ __('boards.delete_title') }}</h2>
                <p id="bd-text" class="text-ink/80">{{ __('boards.delete_text') }}</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn" wire:click="$set('confirmDelete', false)" autofocus>{{ __('boards.cancel') }}</button>
                    <button type="button" class="btn-danger" wire:click="delete">{!! icon_svg('bx-trash', 'size-5') !!}{{ __('boards.delete') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
