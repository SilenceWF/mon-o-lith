<x-admin.page :title="__('privacy.admin.title')" :lead="__('privacy.admin.lead')">
    {{-- How long --}}
    <section class="glass !rounded-2xl p-5" aria-labelledby="pv-retention">
        <h2 id="pv-retention" class="text-xl font-extrabold">{{ __('privacy.admin.retention') }}</h2>
        <p class="mt-1 text-ink/80">{{ __('privacy.admin.retention_lead') }}</p>
        <form wire:submit="saveRetention" class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach ($definitions as $key => $d)
                <div>
                    <label class="label" for="pv-{{ $key }}">{{ __('privacy.retention.'.$key) }} <span class="font-normal text-ink/70">({{ __('privacy.units.'.$d['unit'].'_short') }})</span></label>
                    <input id="pv-{{ $key }}" type="number" class="field" wire:model="values.{{ $key }}" min="{{ $d['min'] }}" max="{{ $d['max'] }}">
                    <span class="hint">{{ __('privacy.admin.default_is', ['value' => $retention->default($key)]) }}@if ($key === 'leavers') · {{ __('privacy.admin.zero_off') }}@endif
                        @if ($retention->isCustom($key)) · <strong>{{ __('privacy.admin.changed') }}</strong>@endif</span>
                    <x-directory.error for="values.{{ $key }}" />
                </div>
            @endforeach
            <div class="flex flex-wrap items-center gap-2 sm:col-span-2">
                <button class="btn-primary">{{ __('privacy.admin.save') }}</button>
                <button type="button" class="btn-ghost" wire:click="resetRetention" wire:confirm="{{ __('privacy.admin.reset_confirm') }}">{{ __('privacy.admin.reset') }}</button>
            </div>
        </form>
        <p class="mt-3 text-sm text-ink/70">{{ __('privacy.admin.law_note') }}</p>
    </section>

    {{-- What is kept --}}
    <section class="mt-8" aria-labelledby="pv-inventory">
        <h2 id="pv-inventory" class="eyebrow mb-2">{{ __('privacy.admin.inventory') }}</h2>
        <ul class="space-y-2">
            @foreach ($rows as $r)
                <li class="glass !rounded-2xl p-4">
                    <p class="font-extrabold">{{ __('privacy.inventory.'.$r['key'].'.name') }}</p>
                    <dl class="mt-1 grid gap-x-4 gap-y-0.5 text-sm sm:grid-cols-[9rem_1fr]">
                        <dt class="font-bold text-ink/70">{{ __('privacy.cols.what') }}</dt><dd>{{ $r['what'] }}</dd>
                        <dt class="font-bold text-ink/70">{{ __('privacy.cols.why') }}</dt><dd>{{ $r['why'] }}</dd>
                        <dt class="font-bold text-ink/70">{{ __('privacy.cols.basis') }}</dt><dd>{{ $r['basis'] }} <span class="text-ink/60">({{ __('privacy.admin.suggested') }})</span></dd>
                        <dt class="font-bold text-ink/70">{{ __('privacy.cols.retention') }}</dt><dd class="font-semibold">{{ $r['retention'] }}</dd>
                    </dl>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 text-sm"><a class="underline" href="{{ route('privacy') }}" target="_blank" rel="noopener">{{ __('privacy.admin.notice_link') }}</a></p>
    </section>

    {{-- People who left --}}
    <section class="mt-8" aria-labelledby="pv-leavers">
        <h2 id="pv-leavers" class="eyebrow mb-1">{{ __('privacy.admin.leavers') }} · {{ $leavers->count() }}</h2>
        <p class="mb-2 text-sm text-ink/75">{{ __('privacy.admin.leavers_lead') }} {{ trans_choice('privacy.admin.already', $anonymisedCount, ['count' => $anonymisedCount]) }}</p>
        <ul class="space-y-2">
            @forelse ($leavers as $u)
                @php($on = $retention->anonymiseOn($u))
                @php($items = $offboarding[$u->id] ?? [])
                @php($todo = \App\Services\Privacy\Offboarding::needsAction($items))
                <li wire:key="lv-{{ $u->id }}" class="glass flex flex-wrap items-center gap-x-4 gap-y-2 !rounded-2xl px-4 py-3">
                    <div class="min-w-0 flex-1 basis-56">
                        <p class="truncate font-bold">{{ $u->name }} <span class="font-normal text-ink/70">· {{ $u->email }}</span></p>
                        <p class="text-sm text-ink/75">{{ __('privacy.admin.deactivated', ['date' => $u->deactivated_at ? local_dt($u->deactivated_at, 'd/m/Y') : '—']) }} ·
                            {{ $on ? __('privacy.admin.will_be', ['date' => local_dt($on, 'd/m/Y')]) : __('privacy.admin.not_scheduled') }}</p>
                    </div>
                    <a class="btn-ghost btn-sm" href="{{ route('admin.privacy.export', $u) }}">{!! icon_svg('bx-download', 'size-4') !!}{{ __('privacy.admin.download') }}</a>
                    <button type="button" class="btn-danger btn-sm" wire:click="anonymise({{ $u->id }})" wire:confirm="{{ $todo ? __('privacy.admin.anonymise_confirm_todo', ['name' => $u->name, 'what' => \App\Services\Privacy\Offboarding::sentence($items)]) : __('privacy.admin.anonymise_confirm', ['name' => $u->name]) }}">{{ __('privacy.admin.anonymise') }}</button>
                    <div class="basis-full border-t border-line/60 pt-2 text-sm" aria-label="{{ __('privacy.offboarding.title') }}">
                        @if ($items === [])
                            <p class="flex items-center gap-1.5 font-semibold text-ok">{!! icon_svg('bx-check-circle', 'size-4') !!}{{ __('privacy.offboarding.clear') }}</p>
                        @else
                            <ul class="space-y-1">
                                @foreach ($items as $i)
                                    <li class="flex flex-wrap items-baseline gap-x-2">
                                        <span @class(['font-bold', 'text-warn' => $i['todo'], 'text-ink' => ! $i['todo']])>{{ $i['todo'] ? __('privacy.offboarding.todo') : __('privacy.offboarding.note') }}:</span>
                                        <span class="font-semibold">{{ trans_choice('privacy.offboarding.item.'.$i['key'], $i['count'], ['count' => $i['count']]) }}@if ($i['names'] !== []) <span class="font-normal text-ink/75">({{ implode(', ', $i['names']) }})</span>@endif</span>
                                        <span class="text-ink/70">{{ __('privacy.offboarding.fate.'.$i['key']) }}</span>
                                        @if ($i['url'])<a class="underline" href="{{ $i['url'] }}">{{ __('privacy.offboarding.open') }}</a>@endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </li>
            @empty
                <li class="glass !rounded-2xl p-5 text-center text-ink/70">{{ __('privacy.admin.no_leavers') }}</li>
            @endforelse
        </ul>
    </section>

    {{-- A person's data on request --}}
    <section class="glass mt-8 !rounded-2xl p-5" aria-labelledby="pv-person">
        <h2 id="pv-person" class="text-xl font-extrabold">{{ __('privacy.admin.person') }}</h2>
        <p class="mt-1 text-ink/80">{{ __('privacy.admin.person_lead') }}</p>
        <label class="label mt-3" for="pv-find">{{ __('privacy.admin.find') }}</label>
        <input id="pv-find" type="search" class="field max-w-md" wire:model.live.debounce.300ms="find" autocomplete="off">
        @if ($people->isNotEmpty())
            <ul class="mt-3 space-y-1">
                @foreach ($people as $p)
                    <li class="flex flex-wrap items-center gap-3"><span class="min-w-0 flex-1 truncate font-semibold">{{ $p->name }} <span class="font-normal text-ink/70">· {{ $p->email }}</span></span>
                        <a class="btn btn-sm" href="{{ route('admin.privacy.export', $p) }}">{!! icon_svg('bx-download', 'size-4') !!}{{ __('privacy.admin.download') }}</a></li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- A visitor asks to be forgotten --}}
    <section class="glass mt-8 !rounded-2xl p-5" aria-labelledby="pv-visitor">
        <h2 id="pv-visitor" class="text-xl font-extrabold">{{ __('privacy.admin.visitor') }}</h2>
        <p class="mt-1 text-ink/80">{{ __('privacy.admin.visitor_lead', ['days' => $retention->value('visitors')]) }}</p>
        <label class="label mt-3" for="pv-find-visitor">{{ __('privacy.admin.visitor_find') }}</label>
        <input id="pv-find-visitor" type="search" class="field max-w-md" wire:model.live.debounce.300ms="findVisitor" autocomplete="off">
        @if ($visitors->isNotEmpty())
            <ul class="mt-3 space-y-1">
                @foreach ($visitors as $v)
                    <li wire:key="pv-v-{{ $v->id }}" class="flex flex-wrap items-center gap-3"><span class="min-w-0 flex-1 truncate font-semibold">{{ $v->name }} <span class="font-normal text-ink/70">· {{ collect([$v->company, $v->email, $v->expected_on->format('d/m/Y')])->filter()->implode(' · ') }}</span></span>
                        <button type="button" class="btn btn-sm !text-bad" wire:click="eraseVisitor({{ $v->id }})" wire:confirm="{{ __('privacy.admin.visitor_confirm', ['name' => $v->name]) }}">{!! icon_svg('bx-trash', 'size-4') !!}{{ __('privacy.admin.visitor_delete') }}</button></li>
                @endforeach
            </ul>
        @elseif (mb_strlen(trim($findVisitor)) >= 3)
            <p class="mt-3 text-ink/75">{{ __('privacy.admin.visitor_none') }}</p>
        @endif
    </section>

    {{-- The audit trail --}}
    <section class="glass mt-8 !rounded-2xl p-5" aria-labelledby="pv-audit">
        <h2 id="pv-audit" class="text-xl font-extrabold">{{ __('privacy.admin.audit') }}</h2>
        <p class="mt-1 text-ink/80">{{ __('privacy.admin.audit_lead') }}</p>
        <button type="button" class="btn mt-3" wire:click="verifyAudit">{!! icon_svg('bx-check-shield', 'size-5') !!}{{ __('privacy.admin.verify') }}</button>
        @if ($auditResult)<p class="mt-3 font-bold" role="status">{{ $auditResult }}</p>@endif
    </section>
</x-admin.page>
