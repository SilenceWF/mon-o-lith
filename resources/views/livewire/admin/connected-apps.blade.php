<section class="card lg:col-span-2" id="apps" aria-labelledby="ca-title">
    <h2 id="ca-title" class="text-xl">{{ __('integrations.title') }}</h2>
    <p class="mt-1 max-w-3xl text-ink/75">{{ __('integrations.lead') }}</p>

    <p class="mt-3 text-sm"><span class="text-muted">{{ __('integrations.endpoint') }}:</span> <code class="break-all font-bold" translate="no">{{ $hubUrl }}</code></p>
    <p class="hint">{{ __('integrations.endpoint_hint') }}</p>

    @if ($secret)
        <div class="mt-4 rounded-xl border border-warn/40 bg-warn/10 p-4" role="status">
            <p class="font-extrabold">{{ __('integrations.secret_title', ['name' => $secretFor]) }}</p>
            <p class="text-sm">{{ __('integrations.secret_once') }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-2" x-data="{ copied: false }">
                <code class="break-all rounded-lg bg-surface px-2 py-1 font-mono text-sm" translate="no" x-ref="s">{{ $secret }}</code>
                <button type="button" class="btn btn-sm" x-on:click="navigator.clipboard ? navigator.clipboard.writeText($refs.s.textContent).then(() => copied = true) : getSelection().selectAllChildren($refs.s)">{!! icon_svg('bx-copy', 'size-4') !!}{{ __('integrations.copy') }}</button>
                <span class="text-sm font-bold text-ok" x-show="copied" x-cloak>✓</span>
            </div>
        </div>
    @endif

    @if ($unknownCall)
        <p class="mt-4 text-sm font-bold text-bad" role="status">{{ __('integrations.refused.unknown', ['when' => local_dt($unknownCall['at'], 'd/m/Y H:i'), 'id' => $unknownCall['key']]) }}</p>
    @endif

    <ul class="mt-4 space-y-2">
        @forelse ($apps as $app)
            <li wire:key="ca-{{ $app->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-line bg-surface/50 px-4 py-3">
                <div class="min-w-0 flex-1 basis-60">
                    <p class="flex flex-wrap items-center gap-2"><span class="font-extrabold">{{ $app->name }}</span><span class="tag font-mono" translate="no">{{ $app->key }}</span>
                        <span @class(['tag', '!bg-ok/15 !text-ok' => $app->enabled])>{{ __($app->enabled ? 'integrations.enabled' : 'integrations.disabled') }}</span></p>
                    <p class="text-sm text-ink/75">{{ $app->last_synced_at ? __('integrations.last', ['when' => local_dt($app->last_synced_at, 'd/m/Y H:i'), 'matched' => $app->last_result['matched'] ?? 0, 'unknown' => $app->last_result['unknown'] ?? 0]) : __('integrations.never') }}
                        · {{ trans_choice('integrations.open_notices', $app->alerts_count, ['count' => $app->alerts_count]) }}</p>
                    @if ($address = $app->last_result['address'] ?? null)
                        <p class="text-sm text-ink/75">{{ __('integrations.app_address') }} <code class="break-all" translate="no">{{ $address }}</code></p>
                    @endif
                    @if ($refusal = $refusals[$app->id])
                        <p class="mt-1 text-sm font-bold text-bad">{{ __('integrations.refused.'.$refusal['reason'], ['when' => local_dt($refusal['at'], 'd/m/Y H:i'), 'minutes' => $refusal['minutes']]) }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-1">
                    <button type="button" class="btn-ghost btn-sm" wire:click="toggle({{ $app->id }})">{{ __($app->enabled ? 'integrations.turn_off' : 'integrations.turn_on') }}</button>
                    <button type="button" class="btn-ghost btn-sm" wire:click="rotate({{ $app->id }})" wire:confirm="{{ __('integrations.rotate_confirm') }}">{{ __('integrations.rotate') }}</button>
                    <button type="button" class="btn-ghost btn-sm !text-bad" wire:click="remove({{ $app->id }})" wire:confirm="{{ __('integrations.remove_confirm', ['name' => $app->name]) }}">{{ __('integrations.remove') }}</button>
                </div>
            </li>
        @empty
            <li class="text-ink/70">{{ __('integrations.none') }}</li>
        @endforelse
    </ul>

    <form wire:submit="add" class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <div><label class="label" for="ca-name">{{ __('integrations.name') }}</label><input id="ca-name" class="field" wire:model="name" maxlength="80" autocomplete="off"><span class="hint">{{ __('integrations.name_hint') }}</span><x-directory.error for="name" /></div>
        <div><label class="label" for="ca-key">{{ __('integrations.key') }}</label><input id="ca-key" class="field" wire:model="key" maxlength="40" autocomplete="off"><span class="hint">{{ __('integrations.key_hint') }}</span><x-directory.error for="key" /></div>
        <button class="btn-primary">{!! icon_svg('bx-plus', 'size-4') !!}{{ __('integrations.add') }}</button>
    </form>
</section>
