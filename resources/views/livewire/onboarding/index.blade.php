<div>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-3xl sm:text-4xl">{{ __('onboarding.title') }}</h1>
            <p class="mt-1 max-w-2xl text-ink/80">{{ __('onboarding.lead') }}</p>
        </div>
        @if ($manage)<button type="button" class="btn-primary" wire:click="openStart">{!! icon_svg('bx-user-plus', 'size-5') !!}{{ __('onboarding.start.button') }}</button>@endif
    </div>

    @if (session('status'))<p class="glass mt-4 !rounded-2xl p-3 font-semibold text-ok" role="status">{{ session('status') }}</p>@endif

    @if ($starting)
        <form wire:submit="start" class="glass mt-5 !rounded-2xl p-5" aria-labelledby="ob-start">
            <h2 id="ob-start" class="text-xl font-extrabold">{{ __('onboarding.start.title') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="ob-user">{{ __('onboarding.start.person') }}</label>
                    <select id="ob-user" class="field" wire:model.live="userId">
                        <option value="">{{ __('onboarding.start.choose') }}</option>
                        @foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}@unless ($p->is_active) ({{ __('onboarding.start.inactive') }})@endunless</option>@endforeach
                    </select>
                    <span class="hint">{{ __('onboarding.start.person_hint') }}</span>
                    <x-directory.error for="userId" />
                    @if ($preview)<p class="mt-2 text-sm font-semibold text-ink/80">{{ __('onboarding.start.will_use', ['templates' => $preview['names'] ?: '—', 'count' => $preview['count']]) }}</p>@endif
                </div>
                <div>
                    <label class="label" for="ob-date">{{ __('onboarding.start.date') }}</label>
                    <input id="ob-date" type="date" class="field" wire:model="startDate">
                    <x-directory.error for="startDate" />
                </div>
                <div>
                    <label class="label" for="ob-mgr">{{ __('onboarding.start.manager') }}</label>
                    <select id="ob-mgr" class="field" wire:model="managerId">
                        <option value="">{{ __('onboarding.start.no_manager') }}</option>
                        @foreach ($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
                    </select>
                    <span class="hint">{{ __('onboarding.start.manager_hint') }}</span>
                    <x-directory.error for="managerId" />
                </div>
            </div>
            <div class="mt-5 flex flex-wrap gap-2">
                <button class="btn-primary">{{ __('onboarding.start.submit') }}</button>
                <button type="button" class="btn-ghost" wire:click="closeStart">{{ __('onboarding.start.close') }}</button>
            </div>
        </form>
    @endif

    <section class="mt-7" aria-labelledby="ob-wait">
        <h2 id="ob-wait" class="eyebrow mb-2">{{ __('onboarding.waiting.title') }} · {{ $waiting->count() }}</h2>
        <ul class="space-y-2">
            @forelse ($waiting as $item)
                @php($overdue = $item->due_on->format('Y-m-d') < $today)
                <li wire:key="w-{{ $item->id }}" class="glass flex flex-wrap items-center gap-x-4 gap-y-1 !rounded-2xl px-4 py-3">
                    <div class="min-w-0 flex-1 basis-60">
                        <a href="{{ route('onboarding.show', $item->onboarding_id) }}" wire:navigate class="font-extrabold underline">{{ $item->label() }}</a>
                        <p class="text-sm text-ink/75">{{ __('onboarding.waiting.for', ['name' => $item->onboarding->user->name]) }} · <span @class(['font-bold text-bad' => $overdue])>{{ __($overdue ? 'onboarding.waiting.overdue' : 'onboarding.waiting.due', ['date' => $item->due_on->format('d/m')]) }}</span></p>
                    </div>
                </li>
            @empty
                <li class="glass !rounded-2xl p-4 text-center text-ink/70">{{ __('onboarding.waiting.none') }}</li>
            @endforelse
        </ul>
    </section>

    <section class="mt-8" aria-labelledby="ob-lists">
        <h2 id="ob-lists" class="eyebrow mb-2">{{ __('onboarding.list.title') }} · {{ $lists->count() }}</h2>
        <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($lists as $o)
                @php([$d, $t] = $svc->progress($o))
                <li wire:key="o-{{ $o->id }}" class="glass !rounded-2xl p-4">
                    <p class="flex flex-wrap items-center gap-2"><span class="font-extrabold">{{ $o->user_id === $me->id ? __('onboarding.list.mine') : $o->user->name }}</span>
                        @if ($o->isComplete())<span class="tag !bg-ok/15 !text-ok">{{ __('onboarding.list.finished') }}</span>@endif</p>
                    <p class="text-sm text-ink/75">{{ __('onboarding.list.starts', ['date' => $o->start_date->format('d/m/Y')]) }}@if ($o->manager) · {{ __('onboarding.list.manager', ['name' => $o->manager->name]) }}@endif</p>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-line" aria-hidden="true"><div class="h-full rounded-full bg-brand" style="width: {{ $t ? round($d / $t * 100) : 0 }}%"></div></div>
                    <p class="mt-1 text-sm font-semibold">{{ __('onboarding.list.progress', ['done' => $d, 'total' => $t]) }}</p>
                    <a href="{{ route('onboarding.show', $o) }}" wire:navigate class="btn-ghost btn-sm mt-2">{{ __('onboarding.list.open') }}{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</a>
                </li>
            @empty
                <li class="glass col-span-full !rounded-2xl p-4 text-center text-ink/70">{{ __('onboarding.list.none') }}</li>
            @endforelse
        </ul>
    </section>
</div>
