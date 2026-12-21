<x-admin.page :title="__('announcements.admin.title')" :lead="__('announcements.admin.lead')">
    <div class="mb-5"><button type="button" class="btn-primary" wire:click="create">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('announcements.admin.new') }}</button></div>

    @if ($editing)
        <form wire:submit="save" class="glass mb-8 !rounded-2xl p-5" aria-labelledby="an-form">
            <h2 id="an-form" class="text-xl font-extrabold">{{ $editId ? __('announcements.admin.edit') : __('announcements.admin.new') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('announcements.admin.headline') }}</legend>
                    <div class="grid gap-2">
                        @foreach ($locales as $l)
                            <div class="flex items-center gap-2"><span class="tag w-9 justify-center uppercase">{{ $l }}</span><label class="sr-only" for="an-t-{{ $l }}">{{ __('announcements.admin.headline') }} ({{ strtoupper($l) }})</label><input id="an-t-{{ $l }}" class="field" wire:model="title.{{ $l }}" maxlength="160" autocomplete="off"></div>
                            <x-directory.error for="title.{{ $l }}" />
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('announcements.admin.text') }}</legend>
                    <div class="grid gap-2">
                        @foreach ($locales as $l)
                            <div class="flex items-start gap-2"><span class="tag mt-2 w-9 justify-center uppercase">{{ $l }}</span><label class="sr-only" for="an-b-{{ $l }}">{{ __('announcements.admin.text') }} ({{ strtoupper($l) }})</label><textarea id="an-b-{{ $l }}" class="field !min-h-16 py-2" rows="2" wire:model="body.{{ $l }}" maxlength="600"></textarea></div>
                        @endforeach
                    </div>
                    <span class="hint">{{ __('announcements.admin.text_hint') }}</span>
                </fieldset>
                <fieldset>
                    <legend class="label">{{ __('announcements.admin.level') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Models\Announcement::LEVELS as $lv)
                            <label class="chip cursor-pointer has-[:checked]:!border-brand has-[:checked]:!bg-brand has-[:checked]:!text-on-brand"><input type="radio" class="sr-only" wire:model="level" value="{{ $lv }}">{{ __('announcements.levels.'.$lv) }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="label">{{ __('announcements.admin.audience') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['all', 'departments'] as $au)
                            <label class="chip cursor-pointer has-[:checked]:!border-brand has-[:checked]:!bg-brand has-[:checked]:!text-on-brand"><input type="radio" class="sr-only" wire:model.live="audience" value="{{ $au }}">{{ __('announcements.audience.'.$au) }}</label>
                        @endforeach
                    </div>
                </fieldset>
                @if ($audience === 'departments')
                    <fieldset class="sm:col-span-2">
                        <legend class="label">{{ __('announcements.admin.departments') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($departments as $d)
                                <label class="chip cursor-pointer has-[:checked]:!border-brand has-[:checked]:!bg-brand has-[:checked]:!text-on-brand"><input type="checkbox" class="sr-only" wire:model="departmentIds" value="{{ $d->id }}">{{ loc($d->name) }}</label>
                            @endforeach
                        </div>
                        <x-directory.error for="departmentIds" />
                    </fieldset>
                @endif
                <div>
                    <label class="label" for="an-starts">{{ __('announcements.admin.starts') }}</label>
                    <input id="an-starts" type="datetime-local" class="field" wire:model="starts">
                    <span class="hint">{{ __('announcements.admin.starts_hint') }}</span>
                    <x-directory.error for="starts" />
                </div>
                <div>
                    <label class="label" for="an-ends">{{ __('announcements.admin.ends') }}</label>
                    <input id="an-ends" type="datetime-local" class="field" wire:model="ends">
                    <span class="hint">{{ __('announcements.admin.ends_hint') }}</span>
                    <x-directory.error for="ends" />
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="an-link">{{ __('announcements.admin.link') }}</label>
                    <input id="an-link" class="field" wire:model="link" maxlength="300" autocomplete="off" placeholder="https://…">
                    <span class="hint">{{ __('announcements.admin.link_hint') }}</span>
                    <x-directory.error for="link" />
                </div>
                <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('announcements.admin.dismissible') }}<span class="block text-sm font-normal text-ink/70">{{ __('announcements.admin.dismissible_hint') }}</span></span><input type="checkbox" class="switch" wire:model="dismissible"></label>
                <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('announcements.admin.notify') }}<span class="block text-sm font-normal text-ink/70">{{ __('announcements.admin.notify_hint') }}</span></span><input type="checkbox" class="switch" wire:model="notify"></label>
            </div>
            <div class="mt-5 flex flex-wrap gap-2">
                <button class="btn-primary">{{ __('announcements.admin.save') }}</button>
                <button type="button" class="btn-ghost" wire:click="cancel">{{ __('ui.close') }}</button>
            </div>
        </form>
    @endif

    @foreach ([['live', $live], ['scheduled', $scheduled], ['past', $past]] as [$key, $list])
        <section class="mt-6" aria-labelledby="an-{{ $key }}">
            <h2 id="an-{{ $key }}" class="eyebrow mb-2">{{ __('announcements.admin.groups.'.$key) }} · {{ $list->count() }}</h2>
            <ul class="space-y-2">
                @forelse ($list as $a)
                    <li wire:key="an-{{ $key }}-{{ $a->id }}" class="glass flex flex-wrap items-center gap-x-4 gap-y-2 !rounded-2xl px-4 py-3">
                        <div class="min-w-0 flex-1 basis-60">
                            <p class="flex flex-wrap items-center gap-2"><span class="font-extrabold">{{ $a->heading() }}</span>
                                <span @class(['tag', '!bg-warn/15 !text-warn' => $a->level === 'warning', '!bg-bad/15 !text-bad' => $a->level === 'urgent'])>{{ __('announcements.levels.'.$a->level) }}</span>
                                <span class="tag">{{ $a->audience === 'all' ? __('announcements.audience.all') : $a->departments->map(fn ($d) => loc($d->name))->implode(', ') }}</span></p>
                            <p class="text-sm text-ink/75">
                                {{ $a->starts_at ? local_dt($a->starts_at, 'd/m/Y H:i') : __('announcements.admin.from_creation') }} → {{ $a->ends_at ? local_dt($a->ends_at, 'd/m/Y H:i') : __('announcements.admin.until_ended') }}
                                @if ($a->notify) · {{ $a->notified_at ? __('announcements.admin.notified') : __('announcements.admin.to_notify') }}@endif
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-1">
                            <button type="button" class="btn-ghost btn-sm" wire:click="edit({{ $a->id }})">{{ __('announcements.admin.edit_short') }}</button>
                            @if ($key !== 'past')<button type="button" class="btn-ghost btn-sm" wire:click="endNow({{ $a->id }})" wire:confirm="{{ __('announcements.admin.end_confirm') }}">{{ __('announcements.admin.end') }}</button>@endif
                            <button type="button" class="btn-ghost btn-sm !text-bad" wire:click="remove({{ $a->id }})" wire:confirm="{{ __('announcements.admin.delete_confirm') }}">{{ __('announcements.admin.delete') }}</button>
                        </div>
                    </li>
                @empty
                    <li class="glass !rounded-2xl p-4 text-center text-ink/70">{{ __('announcements.admin.none') }}</li>
                @endforelse
            </ul>
        </section>
    @endforeach
</x-admin.page>
