<div>
    <h1 class="text-3xl sm:text-4xl">{{ __('people.title') }}</h1>
    <p class="mt-1 max-w-2xl text-ink/75">{{ __('people.lead') }}</p>

    <div class="glass mt-5 flex flex-wrap items-end gap-3 !rounded-2xl p-4">
        <div class="min-w-0 flex-1 basis-64">
            <label class="label" for="p-q">{{ __('people.search') }}</label>
            <input id="p-q" type="search" class="field" wire:model.live.debounce.250ms="q" placeholder="{{ __('people.search_hint') }}" autocomplete="off">
        </div>
        <div>
            <label class="label" for="p-dept">{{ __('people.department') }}</label>
            <select id="p-dept" class="field" wire:model.live="department">
                <option value="">{{ __('people.all_departments') }}</option>
                @foreach ($departments as $d)<option value="{{ $d->key }}">{{ $d->label() }}</option>@endforeach
            </select>
        </div>
        @if ($takesPart)
            <div>
                <label class="label" for="p-where">{{ __('presence.people.where') }}</label>
                <select id="p-where" class="field" wire:model.live="where" aria-describedby="p-where-hint">
                    <option value="">{{ __('presence.people.anyone') }}</option>
                    @foreach (\App\Models\Presence::STATUSES as $s)<option value="{{ $s }}">{{ __('presence.statuses.'.$s) }}</option>@endforeach
                </select>
            </div>
        @endif
        <p class="pb-2 text-sm font-bold text-ink/75" role="status">{{ trans_choice('people.count', $total, ['count' => $total]) }}</p>
    </div>

    @if ($takesPart)
        <p id="p-where-hint" class="mt-2 text-sm text-ink/70">{{ __('presence.people.hint') }} <a class="font-bold underline" href="{{ route('presence.index') }}" wire:navigate>{{ __('presence.people.plan') }}</a></p>
    @endif

    <ul class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($people as $p)
            <li wire:key="p-{{ $p->id }}" class="glass flex items-center gap-3 !rounded-2xl px-4 py-3">
                <span class="avatar !size-12 !rounded-2xl" aria-hidden="true">{{ $p->initials() }}</span>
                <div class="min-w-0">
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5"><span class="truncate font-extrabold">{{ $p->name }}</span>
                        @if (isset($said[$p->id]))<span @class(['tag', '!bg-ok/15 !text-ok' => $said[$p->id] === 'office', 'opacity-80' => $said[$p->id] === 'away'])>{!! icon_svg(['office' => 'bx-buildings', 'remote' => 'bx-home', 'away' => 'bx-trip'][$said[$p->id]], 'size-3.5') !!}{{ __('presence.statuses.'.$said[$p->id]) }}</span>@endif
                    </p>
                    @if ($p->job_title)<p class="truncate text-sm text-ink/80">{{ $p->job_title }}</p>@endif
                    <p class="truncate text-sm text-ink/70">{{ $p->departments->map(fn ($d) => $byId[$d->id]->label())->implode(' · ') }}</p>
                    <a class="inline-flex min-h-8 items-center gap-1 truncate text-sm font-bold underline" href="mailto:{{ $p->email }}">{!! icon_svg('bx-envelope', 'size-4') !!}<span class="truncate">{{ $p->email }}</span></a>
                </div>
            </li>
        @empty
            <li class="glass col-span-full !rounded-2xl p-8 text-center">
                <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-soft text-brand">{!! icon_svg('bx-group', 'size-8') !!}</span>
                <p class="mt-3 text-lg font-extrabold">{{ __('people.none') }}</p>
            </li>
        @endforelse
    </ul>

    @if ($total > $people->count())
        <div class="mt-5 text-center"><button type="button" class="btn" wire:click="more">{{ __('people.more', ['count' => $total - $people->count()]) }}</button></div>
    @endif
</div>
