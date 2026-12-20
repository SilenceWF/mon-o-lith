{{-- One visitor. $v, $showHost: show who they are visiting. $actions: 'host' (change/cancel), or 'desk' (check in/out) --}}
@php($status = $v->status())
@php($missed = $status === 'expected' && $v->expected_on->format('Y-m-d') < \App\Services\Rooms\Zone::now()->format('Y-m-d'))
<li wire:key="v-{{ $v->id }}" @class(['glass flex flex-wrap items-center gap-x-4 gap-y-2 !rounded-2xl px-4 py-3', 'ring-2 ring-brand' => ($highlight ?? null) === $v->id]) @if (($highlight ?? null) === $v->id) x-init="$el.scrollIntoView({ block: 'center' })" @endif>
    <span class="avatar !size-11 !rounded-xl" aria-hidden="true">{{ mb_strtoupper(mb_substr($v->name, 0, 1)) }}</span>
    <div class="min-w-0 flex-1 basis-60">
        <p class="flex flex-wrap items-center gap-2">
            <span class="truncate text-lg font-extrabold">{{ $v->name }}</span>
            <span @class(['tag', '!bg-ok/15 !text-ok' => $status === 'arrived', '!bg-bad/15 !text-bad' => $missed, 'opacity-80' => $status === 'left'])>{{ $missed ? __('visitors.status.missed') : __('visitors.status.'.$status) }}</span>
            @if ($v->badge)<span class="tag">{{ __('visitors.badge', ['badge' => $v->badge]) }}</span>@endif
            @if ($v->invited_at && $status === 'expected')<span class="tag" title="{{ __('visitors.invite.sent_on', ['when' => local_dt($v->invited_at, 'd/m/Y H:i')]) }}">{{ __('visitors.invite.tag') }}</span>@endif
        </p>
        <p class="truncate text-sm text-ink/75">
            {{ collect([$v->company, $v->purpose])->filter()->implode(' · ') }}
        </p>
        <p class="truncate text-sm font-semibold text-ink/70">
            {{ collect([
                $v->expected_time,
                $showHost && $v->host ? __('visitors.visiting', ['host' => $v->host->name]) : null,
                $v->arrived_at ? __('visitors.arrived_at', ['time' => local_dt($v->arrived_at, 'H:i')]) : null,
                $v->left_at ? __('visitors.left_at', ['time' => local_dt($v->left_at, 'H:i')]) : null,
            ])->filter()->implode(' · ') }}
        </p>
        @if ($actions === 'desk' && $status === 'expected' && $v->code)<p class="mt-0.5 text-sm text-ink/70">{{ __('visitors.desk.code') }} <span class="font-mono font-bold tracking-wider" translate="no">{{ $v->codeLabel() }}</span></p>@endif
        @if ($v->plate || $v->phone || $v->notes)
            <p class="mt-0.5 truncate text-sm text-ink/70">
                @if ($v->plate){!! icon_svg('bx-car', 'inline size-4 align-text-bottom') !!} {{ $v->plate }} @endif
                @if ($v->phone)&nbsp;{!! icon_svg('bx-phone', 'inline size-4 align-text-bottom') !!} {{ $v->phone }} @endif
                @if ($v->notes)&nbsp;{!! icon_svg('bx-note', 'inline size-4 align-text-bottom') !!} {{ $v->notes }}@endif
            </p>
        @endif
    </div>
    <div class="flex flex-wrap items-center gap-1">
        @if ($actions === 'desk')
            @if ($status === 'expected')
                <button type="button" class="btn-primary btn-sm" wire:click="arrived({{ $v->id }})">{!! icon_svg('bx-log-in', 'size-4') !!}{{ __('visitors.btn_arrived') }}</button>
            @elseif ($status === 'arrived')
                <button type="button" class="btn-primary btn-sm" wire:click="left({{ $v->id }})">{!! icon_svg('bx-log-out', 'size-4') !!}{{ __('visitors.left') }}</button>
                <button type="button" class="btn-ghost btn-sm" wire:click="undo({{ $v->id }})" wire:confirm="{{ __('visitors.undo_confirm') }}">{{ __('visitors.undo') }}</button>
            @endif
        @endif
        @if (in_array($status, ['expected']))
            <button type="button" class="btn-ghost btn-sm" wire:click="openSheet({{ $v->id }})">{{ __('visitors.edit_short') }}</button>
            <button type="button" class="btn-ghost btn-sm !text-bad" wire:click="cancel({{ $v->id }})" wire:confirm="{{ __('visitors.cancel_confirm', ['name' => $v->name]) }}">{{ __('visitors.cancel') }}</button>
        @endif
    </div>
</li>
