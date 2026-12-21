<x-admin.page :title="__('onboarding.admin.title')" :lead="__('onboarding.admin.lead')">
    <div class="mb-5"><button type="button" class="btn-primary" wire:click="create">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('onboarding.admin.new') }}</button></div>

    @if ($editing)
        <form wire:submit="save" class="glass mb-8 !rounded-2xl p-5" aria-labelledby="ot-form">
            <h2 id="ot-form" class="text-xl font-extrabold">{{ $editId ? __('onboarding.admin.edit') : __('onboarding.admin.new') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <fieldset>
                    <legend class="label">{{ __('onboarding.admin.name') }}</legend>
                    <div class="grid gap-2">
                        @foreach ($locales as $l)
                            <div class="flex items-center gap-2"><span class="tag w-9 justify-center uppercase">{{ $l }}</span><label class="sr-only" for="ot-n-{{ $l }}">{{ __('onboarding.admin.name') }} ({{ strtoupper($l) }})</label><input id="ot-n-{{ $l }}" class="field" wire:model="name.{{ $l }}" maxlength="120" autocomplete="off"></div>
                            <x-directory.error for="name.{{ $l }}" />
                        @endforeach
                    </div>
                </fieldset>
                <div>
                    <label class="label" for="ot-dept">{{ __('onboarding.admin.department') }}</label>
                    <select id="ot-dept" class="field" wire:model="departmentId">
                        <option value="">{{ __('onboarding.admin.everybody') }}</option>
                        @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach
                    </select>
                </div>
            </div>

            <h3 class="eyebrow mb-2 mt-6">{{ __('onboarding.admin.steps') }}</h3>
            <ol class="space-y-3">
                @foreach ($steps as $i => $s)
                    <li wire:key="st-{{ $i }}" class="rounded-2xl border border-line bg-surface/50 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-extrabold">{{ __('onboarding.admin.step', ['n' => $i + 1]) }}</p>
                            <div class="flex gap-1">
                                <button type="button" class="icon-btn" wire:click="moveStep({{ $i }}, 'up')" @disabled($i === 0) aria-label="{{ __('onboarding.admin.up') }}">{!! icon_svg('bx-chevron-up', 'size-5') !!}</button>
                                <button type="button" class="icon-btn" wire:click="moveStep({{ $i }}, 'down')" @disabled($i === count($steps) - 1) aria-label="{{ __('onboarding.admin.down') }}">{!! icon_svg('bx-chevron-down', 'size-5') !!}</button>
                                <button type="button" class="btn-ghost btn-sm !text-bad" wire:click="removeStep({{ $i }})" @disabled(count($steps) === 1)>{{ __('onboarding.admin.remove') }}</button>
                            </div>
                        </div>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            <fieldset class="sm:col-span-2">
                                <legend class="label">{{ __('onboarding.admin.step_title') }}</legend>
                                <div class="grid gap-2">
                                    @foreach ($locales as $l)
                                        <div class="flex items-center gap-2"><span class="tag w-9 justify-center uppercase">{{ $l }}</span><label class="sr-only" for="st-{{ $i }}-t-{{ $l }}">{{ __('onboarding.admin.step_title') }} ({{ strtoupper($l) }})</label><input id="st-{{ $i }}-t-{{ $l }}" class="field" wire:model="steps.{{ $i }}.title.{{ $l }}" maxlength="160" autocomplete="off"></div>
                                        <x-directory.error for="steps.{{ $i }}.title.{{ $l }}" />
                                    @endforeach
                                </div>
                            </fieldset>
                            <fieldset class="sm:col-span-2">
                                <legend class="label">{{ __('onboarding.admin.detail') }}</legend>
                                <div class="grid gap-2">
                                    @foreach ($locales as $l)
                                        <div class="flex items-start gap-2"><span class="tag mt-2 w-9 justify-center uppercase">{{ $l }}</span><label class="sr-only" for="st-{{ $i }}-d-{{ $l }}">{{ __('onboarding.admin.detail') }} ({{ strtoupper($l) }})</label><textarea id="st-{{ $i }}-d-{{ $l }}" class="field !min-h-14 py-2" rows="2" wire:model="steps.{{ $i }}.detail.{{ $l }}" maxlength="600"></textarea></div>
                                    @endforeach
                                </div>
                            </fieldset>
                            <div>
                                <label class="label" for="st-{{ $i }}-o">{{ __('onboarding.admin.owner') }}</label>
                                <select id="st-{{ $i }}-o" class="field" wire:model.live="steps.{{ $i }}.owner">
                                    @foreach (\App\Models\OnboardingStep::OWNERS as $o)<option value="{{ $o }}">{{ __('onboarding.owner.'.$o) }}</option>@endforeach
                                </select>
                            </div>
                            @if ($s['owner'] === 'role')
                                <div>
                                    <label class="label" for="st-{{ $i }}-r">{{ __('onboarding.admin.owner_role') }}</label>
                                    <select id="st-{{ $i }}-r" class="field" wire:model="steps.{{ $i }}.owner_role">
                                        <option value="">…</option>
                                        @foreach ($roles as $r)<option value="{{ $r->key }}">{{ $r->label() }}</option>@endforeach
                                    </select>
                                    <x-directory.error for="steps.{{ $i }}.owner_role" />
                                </div>
                            @endif
                            <div>
                                <label class="label" for="st-{{ $i }}-k">{{ __('onboarding.admin.kind') }}</label>
                                <select id="st-{{ $i }}-k" class="field" wire:model.live="steps.{{ $i }}.kind">
                                    @foreach (\App\Models\OnboardingStep::KINDS as $k)<option value="{{ $k }}">{{ __('onboarding.kinds.'.$k) }}</option>@endforeach
                                </select>
                            </div>
                            @if ($s['kind'] === 'equipment')
                                <div>
                                    <label class="label" for="st-{{ $i }}-c">{{ __('onboarding.admin.category') }}</label>
                                    <select id="st-{{ $i }}-c" class="field" wire:model="steps.{{ $i }}.category">
                                        <option value="">…</option>
                                        @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->label() }}</option>@endforeach
                                    </select>
                                    <x-directory.error for="steps.{{ $i }}.category" />
                                </div>
                            @elseif ($s['kind'] === 'room')
                                <div>
                                    <label class="label" for="st-{{ $i }}-m">{{ __('onboarding.admin.room') }}</label>
                                    <select id="st-{{ $i }}-m" class="field" wire:model="steps.{{ $i }}.room">
                                        <option value="">{{ __('onboarding.admin.any_room') }}</option>
                                        @foreach ($rooms as $room)<option value="{{ $room->id }}">{{ $room->label() }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div><label class="label" for="st-{{ $i }}-tm">{{ __('onboarding.admin.time') }}</label><input id="st-{{ $i }}-tm" type="time" class="field" wire:model="steps.{{ $i }}.time"><x-directory.error for="steps.{{ $i }}.time" /></div>
                                    <div><label class="label" for="st-{{ $i }}-mn">{{ __('onboarding.admin.minutes') }}</label><input id="st-{{ $i }}-mn" type="number" min="15" max="480" step="15" class="field" wire:model="steps.{{ $i }}.minutes"><x-directory.error for="steps.{{ $i }}.minutes" /></div>
                                </div>
                            @endif
                            <div>
                                <label class="label" for="st-{{ $i }}-dy">{{ __('onboarding.admin.day') }}</label>
                                <input id="st-{{ $i }}-dy" type="number" min="-365" max="365" class="field" wire:model="steps.{{ $i }}.day">
                                <span class="hint">{{ __('onboarding.admin.day_hint') }}</span>
                                <x-directory.error for="steps.{{ $i }}.day" />
                            </div>
                            <div>
                                <label class="label" for="st-{{ $i }}-u">{{ __('onboarding.admin.url') }}</label>
                                <input id="st-{{ $i }}-u" class="field" wire:model="steps.{{ $i }}.url" maxlength="300" autocomplete="off" placeholder="https://…">
                                <span class="hint">{{ __('onboarding.admin.url_hint') }}</span>
                                <x-directory.error for="steps.{{ $i }}.url" />
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
            <x-directory.error for="steps" />
            <div class="mt-3"><button type="button" class="btn" wire:click="addStep">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('onboarding.admin.add_step') }}</button></div>

            <div class="mt-5 flex flex-wrap gap-2">
                <button class="btn-primary">{{ __('onboarding.admin.save') }}</button>
                <button type="button" class="btn-ghost" wire:click="cancel">{{ __('onboarding.admin.close') }}</button>
            </div>
        </form>
    @endif

    <ul class="space-y-2">
        @forelse ($templates as $t)
            <li wire:key="t-{{ $t->id }}" class="glass flex flex-wrap items-center gap-x-4 gap-y-2 !rounded-2xl px-4 py-3">
                <div class="min-w-0 flex-1 basis-60">
                    <p class="flex flex-wrap items-center gap-2"><span class="font-extrabold">{{ $t->label() }}</span>
                        <span class="tag">{{ $t->department?->label() ?? __('onboarding.admin.everybody') }}</span>
                        <span class="tag">{{ trans_choice('onboarding.admin.steps_count', $t->steps->count(), ['count' => $t->steps->count()]) }}</span>
                        @if ($t->key)<span class="tag" title="{{ $t->key }}">{{ __('onboarding.admin.from_pack') }}</span>@endif</p>
                    <p class="truncate text-sm text-ink/75">{{ $t->steps->map(fn ($s) => loc($s->title))->take(4)->implode(' · ') }}@if ($t->steps->count() > 4) …@endif</p>
                </div>
                <div class="flex flex-wrap gap-1">
                    <button type="button" class="btn-ghost btn-sm" wire:click="edit({{ $t->id }})">{{ __('onboarding.admin.edit_short') }}</button>
                    <button type="button" class="btn-ghost btn-sm !text-bad" wire:click="remove({{ $t->id }})" wire:confirm="{{ __('onboarding.admin.delete_confirm') }}">{{ __('onboarding.admin.delete') }}</button>
                </div>
            </li>
        @empty
            <li class="glass !rounded-2xl p-4 text-center text-ink/70">{{ __('onboarding.admin.none') }}</li>
        @endforelse
    </ul>
</x-admin.page>
