<div>
    <h1 class="text-3xl sm:text-4xl">{{ __('notifications.title') }}</h1>
    <p class="mt-1 max-w-3xl text-ink/80">{{ __('notifications.lead') }}</p>

    <ul class="mt-4 space-y-1 text-sm text-ink/75">
        <li class="flex items-start gap-2">{!! icon_svg('bx-bell', 'mt-0.5 size-4 shrink-0') !!}<span>{{ __('notifications.channels_help.bell') }}</span></li>
        <li class="flex items-start gap-2">{!! icon_svg('bx-mobile-alt', 'mt-0.5 size-4 shrink-0') !!}<span>
            {{ __('notifications.channels_help.push') }}
            @if (! $pushPossible) <strong>{{ __('notifications.push_unavailable') }}</strong>
            @elseif (! $devices) <strong>{{ __('notifications.push_no_device') }}</strong>@endif
        </span></li>
        <li class="flex items-start gap-2">{!! icon_svg('bx-envelope', 'mt-0.5 size-4 shrink-0') !!}<span>{{ __('notifications.channels_help.mail') }} @if (! $mailPossible)<strong>{{ __('notifications.mail_unavailable') }}</strong>@endif</span></li>
    </ul>

    {{-- When the phone may buzz --}}
    <section class="glass mt-6 !rounded-2xl p-4 sm:p-5" aria-labelledby="ns-calm">
        <h2 id="ns-calm" class="text-xl font-extrabold">{{ __('notifications.calm.title') }}</h2>
        <p class="mt-1 text-sm text-ink/75">{{ __('notifications.calm.hint') }}</p>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            @if ($paused)
                <span class="tag !bg-warn/15 !text-warn">{{ __('notifications.calm.paused_until', ['when' => $paused]) }}</span>
                <button type="button" class="btn btn-sm" wire:click="pause()">{{ __('notifications.calm.resume') }}</button>
            @else
                <span class="text-sm font-bold">{{ __('notifications.calm.pause') }}</span>
                <button type="button" class="btn btn-sm" wire:click="pause('1h')">{{ __('notifications.calm.for_1h') }}</button>
                <button type="button" class="btn btn-sm" wire:click="pause('4h')">{{ __('notifications.calm.for_4h') }}</button>
                <button type="button" class="btn btn-sm" wire:click="pause('morning')">{{ __('notifications.calm.until_morning') }}</button>
            @endif
        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-[auto_1fr] sm:items-end">
            <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('notifications.calm.quiet') }}</span><input type="checkbox" class="switch" wire:model.live="quietOn"></label>
            @if ($quietOn)
                <div class="flex flex-wrap items-end gap-3">
                    <div><label class="label" for="ns-from">{{ __('notifications.calm.from') }}</label><input id="ns-from" type="time" class="field" wire:model.live="quietFrom"></div>
                    <div><label class="label" for="ns-to">{{ __('notifications.calm.to') }}</label><input id="ns-to" type="time" class="field" wire:model.live="quietTo"></div>
                </div>
            @endif
        </div>
        @error('quietTo')<p class="mt-2 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
        @error('quietFrom')<p class="mt-2 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
        <p class="mt-3 text-sm text-ink/70">{{ __('notifications.calm.waits') }}</p>
    </section>

    {{-- The daily summary --}}
    <section class="glass mt-6 !rounded-2xl p-4 sm:p-5" aria-labelledby="ns-digest">
        <h2 id="ns-digest" class="text-xl font-extrabold">{{ __('notifications.digest.title') }}</h2>
        <p class="mt-1 text-sm text-ink/75">{{ __('notifications.digest.hint') }} @if (! $mailPossible)<strong>{{ __('notifications.mail_unavailable') }}</strong>@endif</p>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('notifications.digest.on') }}</span><input type="checkbox" class="switch" wire:model.live="digestOn"></label>
            @if ($digestOn)
                <div>
                    <label class="label" for="ns-hour">{{ __('notifications.digest.time') }}</label>
                    <select id="ns-hour" class="field" wire:model.live.number="digestHour">
                        @foreach (\App\Services\Notifications\Digest::HOURS as $h)<option value="{{ $h }}">{{ sprintf('%02d:00', $h) }}</option>@endforeach
                    </select>
                </div>
                <label class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-line bg-surface/60 px-3"><span class="font-semibold">{{ __('notifications.digest.weekdays') }}</span><input type="checkbox" class="switch" wire:model.live="digestWeekdays"></label>
            @endif
        </div>
    </section>

    {{-- What, and how --}}
    @foreach ($groups as $group => $kinds)
        <section class="mt-7" aria-labelledby="ng-{{ $group }}">
            <h2 id="ng-{{ $group }}" class="eyebrow mb-2">{{ __('notifications.groups.'.$group) }}</h2>
            <ul class="space-y-2">
                @foreach ($kinds as $kind => $def)
                    <li wire:key="k-{{ $kind }}" class="glass flex flex-wrap items-center justify-between gap-x-6 gap-y-3 !rounded-2xl px-4 py-3">
                        <div class="min-w-0 flex-1 basis-64">
                            <h3 class="font-extrabold">{{ __('notifications.kinds.'.$kind.'.name') }}</h3>
                            <p class="text-sm text-ink/75">{{ __('notifications.kinds.'.$kind.'.hint') }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @foreach ($def['channels'] as $channel => $on)
                                @continue($on === null)
                                @php($locked = $def['essential'] && $channel === 'bell')
                                <label class="flex min-h-11 items-center gap-2 rounded-xl border border-line bg-surface/60 px-3 text-sm font-semibold">
                                    <span>{{ __('notifications.channels.'.$channel) }}@if ($locked) <span class="font-normal text-ink/65">· {{ __('notifications.always') }}</span>@endif</span>
                                    <input type="checkbox" class="switch" wire:change="toggle('{{ $kind }}', '{{ $channel }}')" @checked($on) @disabled($locked)>
                                </label>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    <div class="mt-8 flex flex-wrap items-center gap-3">
        <button type="button" class="btn" wire:click="resetAll" wire:confirm="{{ __('notifications.reset_confirm') }}">{{ __('notifications.reset') }}</button>
        <p class="text-sm text-ink/70">{{ __('notifications.reset_hint') }}</p>
    </div>
</div>
