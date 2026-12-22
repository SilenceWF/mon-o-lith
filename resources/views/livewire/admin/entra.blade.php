<div wire:poll.visible.{{ max(30, (int) config('portal.live.poll_seconds', 20) * 3) }}s>
<x-admin.page :title="__('admin.nav.entra')" :lead="__('admin.entra.pending_lead')">
    <div class="grid gap-6">

        {{-- The waiting list --}}
        <section aria-labelledby="queue-title">
            <h2 id="queue-title" class="sr-only">{{ __('admin.entra.pending_title') }}</h2>
            <nav class="mb-4 flex gap-2" aria-label="{{ __('admin.entra.pending_title') }}">
                @foreach (['pending', 'ignored'] as $t)
                    <button type="button" wire:click="$set('tab', '{{ $t }}')" @class([$tab === $t ? 'chip-on' : 'chip']) @if ($tab === $t) aria-current="true" @endif>
                        {{ __('admin.entra.tab_'.$t) }} <span class="font-medium">({{ $counts[$t] ?? 0 }})</span>
                    </button>
                @endforeach
            </nav>

            @if ($tab === 'pending')
                @if ($candidates->isNotEmpty())
                    <div class="card mb-4 grid gap-4 sm:grid-cols-2">
                        @if ($canManage)
                            <div>
                                <span class="label">{{ __('admin.entra.roles_for_all') }}</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($grantableRoles as $role)
                                        <label class="chip has-checked:border-brand has-checked:bg-brand has-checked:text-on-brand has-focus-visible:outline-3">
                                            <input type="checkbox" wire:model="roleIds" value="{{ $role->id }}" class="sr-only">{{ $role->label() }}
                                        </label>
                                    @endforeach
                                </div>
                                @error('roleIds')<span class="hint !text-bad">{{ $message }}</span>@enderror
                            </div>
                            <div>
                                <span class="label">{{ __('admin.entra.extra_departments') }}</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($departments as $d)
                                        <label class="chip has-checked:border-brand has-checked:bg-brand has-checked:text-on-brand has-focus-visible:outline-3">
                                            <input type="checkbox" wire:model="extraDepartments" value="{{ $d->id }}" class="sr-only">{{ $d->label() }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <p class="text-sm text-ink/75 sm:col-span-2">{{ __('admin.entra.needs_manage') }}</p>
                        @endif
                        @error('selected')<p class="text-sm font-semibold text-bad sm:col-span-2" role="alert">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap gap-2 sm:col-span-2">
                            @if ($canManage)
                                <button type="button" class="btn-primary" wire:click="approve" wire:loading.attr="disabled" wire:target="approve">{!! icon_svg('bx-user-plus', 'size-5') !!}{{ __('admin.entra.add_selected') }}</button>
                            @endif
                            <button type="button" class="btn-ghost" wire:click="ignoreSelected" wire:loading.attr="disabled" wire:target="ignoreSelected">{!! icon_svg('bx-hide', 'size-5') !!}{{ __('admin.entra.ignore_selected') }}</button>
                        </div>
                    </div>
                @endif

                <div class="glass !rounded-2xl">
                    <div class="overflow-x-auto rounded-2xl">
                    <table class="w-full text-sm [&_td]:px-4 [&_td]:py-3 [&_th]:px-4 [&_th]:py-3 [&_th]:text-start [&_th]:text-xs [&_th]:font-extrabold [&_th]:tracking-wide [&_th]:text-muted [&_th]:uppercase [&_tr:not(:last-child)]:border-b [&_tr:not(:last-child)]:border-line/60">
                        <thead>
                            <tr>
                                <th class="w-10">
                                    <span class="sr-only">{{ __('admin.entra.select_all') }}</span>
                                    @if ($candidates->isNotEmpty())
                                        <input type="checkbox" class="size-5 accent-brand" aria-label="{{ __('admin.entra.select_all') }}"
                                            @change="$wire.selected = $event.target.checked ? @js($candidates->pluck('id')->map(fn ($i) => (string) $i)->all()) : []">
                                    @endif
                                </th>
                                <th>{{ __('admin.users.name') }}</th>
                                <th class="max-md:hidden">{{ __('admin.entra.job_title') }}</th>
                                <th>{{ __('admin.entra.entra_department') }}</th>
                                <th>{{ __('admin.entra.department') }}</th>
                                <th class="max-md:hidden">{{ __('admin.entra.first_seen') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($candidates as $c)
                                <tr wire:key="candidate-{{ $c->id }}">
                                    <td><input type="checkbox" wire:model="selected" value="{{ $c->id }}" id="c{{ $c->id }}" class="size-5 accent-brand"></td>
                                    <td>
                                        <label for="c{{ $c->id }}" class="cursor-pointer"><span class="font-bold">{{ $c->name }}</span><br><span class="text-xs break-all text-muted">{{ $c->address() }}</span></label>
                                        @if (! empty($suggestions[$c->id]['roles']))
                                            <div class="mt-1 flex flex-wrap items-center gap-1 text-xs text-muted">
                                                {{ __('admin.entra.mapped_roles') }}
                                                @foreach ($suggestions[$c->id]['roles'] as $roleId)
                                                    @if ($rolesById->has($roleId))<span class="tag">{{ $rolesById[$roleId]->label() }}</span>@endif
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-ink/75 max-md:hidden">{{ $c->job_title ?? '—' }}</td>
                                    <td class="text-ink/75">{{ $c->department_hint ?? '—' }}</td>
                                    <td>
                                        <select wire:model="rowDepartment.{{ $c->id }}" class="field !min-h-9 !w-auto text-sm" aria-label="{{ __('admin.entra.department') }}">
                                            <option value="">—</option>
                                            @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td class="whitespace-nowrap text-ink/75 max-md:hidden">{{ local_dt($c->first_seen_at, 'd/m/Y') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="!py-10 text-center text-ink/70">{{ __('admin.entra.empty') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    </div>
                </div>
            @else
                <div class="glass !rounded-2xl">
                    <div class="overflow-x-auto rounded-2xl">
                    <table class="w-full text-sm [&_td]:px-4 [&_td]:py-3 [&_th]:px-4 [&_th]:py-3 [&_th]:text-start [&_th]:text-xs [&_th]:font-extrabold [&_th]:tracking-wide [&_th]:text-muted [&_th]:uppercase [&_tr:not(:last-child)]:border-b [&_tr:not(:last-child)]:border-line/60">
                        <thead><tr><th>{{ __('admin.users.name') }}</th><th>{{ __('admin.entra.job_title') }}</th><th>{{ __('admin.entra.ignored_on') }}</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($candidates as $c)
                                <tr wire:key="ignored-{{ $c->id }}">
                                    <td><span class="font-bold">{{ $c->name }}</span><br><span class="text-xs break-all text-muted">{{ $c->address() }}</span></td>
                                    <td class="text-ink/75">{{ $c->job_title ?? '—' }}</td>
                                    <td class="whitespace-nowrap text-ink/75">{{ local_dt($c->decided_at, 'd/m/Y') }}</td>
                                    <td class="text-end"><button type="button" class="btn-ghost btn-sm" wire:click="restore({{ $c->id }})">{!! icon_svg('bx-undo', 'size-4') !!}{{ __('admin.entra.restore') }}</button></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="!py-10 text-center text-ink/70">{{ __('admin.entra.empty_ignored') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    </div>
                </div>
            @endif
        </section>

        {{-- Rules: Microsoft 365 department / group → role and department --}}
        <section class="card" id="mappings" aria-labelledby="map-title">
            <h2 id="map-title" class="flex items-center gap-2 text-xl">{!! icon_svg('bx-trip', 'size-5') !!}{{ __('admin.entra.mappings') }}</h2>
            <p class="mt-1 max-w-3xl text-ink/75">{{ __('admin.entra.mappings_lead') }}</p>

            <ul class="mt-4 divide-y divide-line/60">
                @forelse ($mappings as $m)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5" wire:key="mapping-{{ $m->id }}">
                        <span class="tag">{{ __('admin.entra.source_'.$m->source) }}</span>
                        <span class="font-bold">{{ $m->match }}</span>
                        <span class="text-muted">{!! icon_svg('bx-right-arrow-alt', 'size-4') !!}</span>
                        @if ($m->role)<span class="tag">{{ $m->role->label() }}</span>@endif
                        @if ($m->department)<span class="tag" style="background: {{ $m->department->color }}; color: {{ $m->department->textColor() }}">{{ $m->department->label() }}</span>@endif
                        @if ($canManage)
                            <button type="button" class="icon-btn ms-auto" wire:click="removeMapping({{ $m->id }})" wire:confirm="{{ __('admin.entra.mapping_confirm_remove') }}" aria-label="{{ __('admin.entra.mapping_remove') }}">{!! icon_svg('bx-trash', 'size-4') !!}</button>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-ink/70">{{ __('admin.entra.mappings_empty') }}</li>
                @endforelse
            </ul>

            @if ($canManage)
                <form wire:submit="addMapping" class="mt-4 grid gap-3 border-t border-line/70 pt-4 sm:grid-cols-2 lg:grid-cols-[13rem_1fr_1fr_1fr_auto] lg:items-end">
                    <div>
                        <label class="label" for="m-source">{{ __('admin.entra.mapping_source') }}</label>
                        <select id="m-source" wire:model="newSource" class="field">
                            <option value="department">{{ __('admin.entra.source_department') }}</option>
                            <option value="group">{{ __('admin.entra.source_group') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="m-match">{{ __('admin.entra.mapping_match') }}</label>
                        <input id="m-match" type="text" wire:model="newMatch" class="field" maxlength="190" autocomplete="off">
                        @error('newMatch')<span class="hint !text-bad">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label class="label" for="m-role">{{ __('admin.entra.mapping_role') }}</label>
                        <select id="m-role" wire:model="newRoleId" class="field">
                            <option value="">—</option>
                            @foreach ($grantableRoles as $role)<option value="{{ $role->id }}">{{ $role->label() }}</option>@endforeach
                        </select>
                        @error('newRoleId')<span class="hint !text-bad">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label class="label" for="m-dept">{{ __('admin.entra.mapping_department') }}</label>
                        <select id="m-dept" wire:model="newDepartmentId" class="field">
                            <option value="">—</option>
                            @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach
                        </select>
                    </div>
                    <button class="btn-dark">{!! icon_svg('bx-plus', 'size-5') !!}{{ __('admin.entra.mapping_add') }}</button>
                </form>
                <p class="hint">{{ __('admin.entra.mapping_hint') }}</p>
            @endif
        </section>

        {{-- The sync: status, settings, run --}}
        <section class="card" id="sync" aria-labelledby="sync-title">
            <h2 id="sync-title" class="flex items-center gap-2 text-xl">{!! icon_svg('bx-refresh', 'size-5') !!}{{ __('admin.entra.title') }}</h2>
            <p class="mt-1 text-ink/75">{{ __('admin.entra.lead') }}</p>

            @if ($missing)
                <p class="mt-3 rounded-xl bg-soft/70 p-3 text-sm">{{ __('admin.entra.not_configured') }}<br><strong>{{ __('admin.entra.missing', ['keys' => implode(', ', $missing)]) }}</strong></p>
            @endif

            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt class="text-muted">{{ __('admin.mail.status') }}</dt>
                <dd @class(['font-semibold', 'text-ok' => $syncOn, 'text-muted' => ! $syncOn])>{{ $syncOn ? __('admin.mail.on') : __('admin.entra.off') }}</dd>
                <dt class="text-muted">{{ __('admin.entra.last_run') }}</dt>
                <dd>
                    @if ($lastRun)
                        {{ local_dt($lastRun['ran_at'] ?? null) }}
                        @if (! empty($lastRun['error']))
                            <span class="block font-semibold text-bad">{{ $lastRun['error'] }}</span>
                        @else
                            <span class="block text-muted">{{ __('admin.entra.summary', ['accounts' => $lastRun['accounts'] ?? 0, 'eligible' => $lastRun['eligible'] ?? 0, 'skipped' => $lastRun['skipped'] ?? 0]) }}</span>
                        @endif
                        @if (! empty($lastRun['brake']) && empty($lastRun['applied_deactivations']))
                            <span class="block font-semibold text-warn">{{ __('admin.entra.brake', ['count' => count($lastRun['deactivate'] ?? [])]) }}</span>
                        @endif
                    @else
                        {{ __('admin.entra.never') }}
                    @endif
                </dd>
            </dl>

            @if ($syncError)
                <p class="mt-3 rounded-xl border border-bad/30 bg-bad/10 p-3 text-sm font-semibold text-bad" role="alert">{{ $syncError }}</p>
            @endif

            @if ($report)
                <div class="mt-4 rounded-2xl border border-line/70 bg-surface/60 p-4 text-sm" role="status">
                    <p class="font-bold">@if ($report['dry_run']){{ __('admin.entra.dry_run_note') }} @endif{{ __('admin.entra.summary', ['accounts' => $report['accounts'], 'eligible' => $report['eligible'], 'skipped' => $report['skipped']]) }}</p>
                    @foreach (['new_candidates', 'linked', 'email_updated', 'reactivate', 'deactivate', 'not_found'] as $key)
                        @if (! empty($report[$key]))
                            <details class="mt-2" @if (in_array($key, ['deactivate', 'new_candidates'])) open @endif>
                                <summary class="cursor-pointer font-bold">{{ __('admin.entra.report.'.$key) }} ({{ count($report[$key]) }})</summary>
                                <ul class="mt-1 list-disc ps-5 text-ink/75">@foreach ($report[$key] as $line)<li>{{ $line }}</li>@endforeach</ul>
                            </details>
                        @endif
                    @endforeach
                    @if ($report['brake'] && ! $report['applied_deactivations'])
                        <p class="mt-3 rounded-xl bg-warn/10 p-3 font-semibold text-warn">{{ __('admin.entra.brake', ['count' => count($report['deactivate'])]) }}</p>
                        @unless ($report['dry_run'])
                            <button type="button" class="btn-danger btn-sm mt-2" wire:click="runSync(false, true)" wire:confirm="{{ __('admin.entra.confirm_force', ['count' => count($report['deactivate'])]) }}">{{ __('admin.entra.force') }}</button>
                        @endunless
                    @endif
                </div>
            @endif

            <form wire:submit="saveSync" class="mt-4 grid gap-3 sm:grid-cols-[auto_1fr]">
                <div class="space-y-3 sm:pt-7">
                    <label class="flex min-h-11 items-center gap-2 font-semibold"><input type="checkbox" wire:model="syncEnabled" class="size-5 accent-brand">{{ __('admin.entra.enabled') }}</label>
                    <label class="flex min-h-11 items-center gap-2 font-semibold"><input type="checkbox" wire:model="groupsEnabled" class="size-5 accent-brand">{{ __('admin.entra.groups_enabled') }}</label>
                </div>
                <div>
                    <label class="label" for="exclusions">{{ __('admin.entra.exclusions') }}</label>
                    <textarea class="field min-h-20 py-2 font-mono text-sm" id="exclusions" wire:model="exclusions" rows="3" placeholder="shared-*"></textarea>
                    <span class="hint">{{ __('admin.entra.exclusions_hint') }}</span>
                    @error('exclusions')<span class="hint !text-bad">{{ $message }}</span>@enderror
                </div>
                <p class="hint sm:col-span-2">{{ __('admin.entra.groups_hint') }}</p>
                <div class="sm:col-span-2"><button class="btn-dark btn-sm">{{ __('admin.common.save') }}</button></div>
            </form>

            @unless ($missing)
                <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-line/70 pt-4">
                    <button type="button" class="btn btn-sm" wire:click="runSync(true)" wire:loading.attr="disabled" wire:target="runSync">{!! icon_svg('bx-vial', 'size-4') !!}{{ __('admin.entra.dry_run') }}</button>
                    @if ($syncOn)
                        <button type="button" class="btn-dark btn-sm" wire:click="runSync(false)" wire:loading.attr="disabled" wire:target="runSync">{!! icon_svg('bx-refresh', 'size-4') !!}{{ __('admin.entra.run_now') }}</button>
                    @endif
                    <span class="text-sm text-muted" wire:loading wire:target="runSync">{{ __('admin.common.working') }}</span>
                </div>
                <p class="hint">{{ __('admin.entra.schedule_hint') }}</p>
            @endunless
        </section>
    </div>
</x-admin.page>
</div>
