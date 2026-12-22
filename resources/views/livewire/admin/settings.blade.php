<x-admin.page :title="__('admin.nav.settings')" :lead="__('admin.settings.lead')">
    <nav class="mb-5 flex flex-wrap gap-2" aria-label="{{ __('admin.settings.sections') }}">
        @foreach (['company', 'branding', 'email', 'system', 'pack'] as $anchor)
            @continue($anchor === 'pack' && ! $canInstallPack)
            <a href="#{{ $anchor }}" class="chip">{{ __('admin.settings.section_'.$anchor) }}</a>
        @endforeach
    </nav>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Company --}}
        <section class="card lg:col-span-2" id="company" aria-labelledby="company-title">
            <h2 id="company-title" class="text-xl">{{ __('admin.settings.company') }}</h2>
            <p class="mt-1 max-w-3xl text-ink/75">{{ __('admin.settings.company_lead') }}</p>

            <form wire:submit="saveCompany" class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="companyName">{{ __('admin.settings.company_name') }}</label>
                    <input id="companyName" type="text" wire:model="companyName" class="field" maxlength="120" required>
                    @error('companyName')<span class="hint !text-bad">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="label" for="legalName">{{ __('admin.settings.legal_name') }}</label>
                    <input id="legalName" type="text" wire:model="legalName" class="field" maxlength="190">
                    <span class="hint">{{ __('admin.settings.legal_name_hint') }}</span>
                </div>
                <div>
                    <label class="label" for="contactEmail">{{ __('admin.settings.contact_email') }}</label>
                    <input id="contactEmail" type="email" wire:model="contactEmail" class="field" maxlength="190" autocomplete="off">
                    @error('contactEmail')<span class="hint !text-bad">{{ $message }}</span>@enderror
                </div>
                <div>
                    <label class="label" for="privacyContact">{{ __('admin.settings.privacy_contact') }}</label>
                    <input id="privacyContact" type="text" wire:model="privacyContact" class="field" maxlength="190" autocomplete="off">
                    <span class="hint">{{ __('admin.settings.privacy_contact_hint') }}</span>
                </div>

                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('admin.settings.hub_name') }}</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($locales as $l)
                            <div>
                                <label class="sr-only" for="hub-{{ $l }}">{{ __('admin.settings.hub_name') }} ({{ strtoupper($l) }})</label>
                                <div class="flex items-center gap-2"><span class="tag w-9 justify-center uppercase">{{ $l }}</span><input id="hub-{{ $l }}" type="text" wire:model="hubName.{{ $l }}" class="field" maxlength="120"></div>
                            </div>
                        @endforeach
                    </div>
                    <span class="hint">{{ __('admin.settings.hub_name_hint') }}</span>
                </fieldset>

                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('admin.settings.frameworks') }}</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($locales as $l)
                            <div>
                                <label class="sr-only" for="fw-{{ $l }}">{{ __('admin.settings.frameworks') }} ({{ strtoupper($l) }})</label>
                                <div class="flex items-center gap-2"><span class="tag w-9 justify-center uppercase">{{ $l }}</span><input id="fw-{{ $l }}" type="text" wire:model="frameworks.{{ $l }}" class="field" maxlength="190"></div>
                            </div>
                        @endforeach
                    </div>
                    <span class="hint">{{ __('admin.settings.frameworks_hint') }}</span>
                </fieldset>

                <div class="sm:col-span-2">
                    <label class="label" for="visitorAddress">{{ __('admin.settings.visitor_address') }}</label>
                    <textarea id="visitorAddress" wire:model="visitorAddress" class="field !min-h-16 py-2" maxlength="300" rows="2"></textarea>
                    <span class="hint">{{ __('admin.settings.visitor_address_hint') }}</span>
                </div>
                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('admin.settings.visitor_info') }}</legend>
                    <div class="grid gap-2">
                        @foreach ($locales as $l)
                            <div class="flex items-start gap-2"><span class="tag mt-2 w-9 justify-center uppercase">{{ $l }}</span><div class="min-w-0 flex-1"><label class="sr-only" for="vi-{{ $l }}">{{ __('admin.settings.visitor_info') }} ({{ strtoupper($l) }})</label><textarea id="vi-{{ $l }}" wire:model="visitorInfo.{{ $l }}" class="field !min-h-16 py-2" maxlength="600" rows="2"></textarea></div></div>
                        @endforeach
                    </div>
                    <span class="hint">{{ __('admin.settings.visitor_info_hint') }}</span>
                </fieldset>
                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('admin.settings.visitor_briefing') }}</legend>
                    <div class="grid gap-2">
                        @foreach ($locales as $l)
                            <div class="flex items-start gap-2"><span class="tag mt-2 w-9 justify-center uppercase">{{ $l }}</span><div class="min-w-0 flex-1"><label class="sr-only" for="vb-{{ $l }}">{{ __('admin.settings.visitor_briefing') }} ({{ strtoupper($l) }})</label><textarea id="vb-{{ $l }}" wire:model="visitorBriefing.{{ $l }}" class="field !min-h-24 py-2" maxlength="1500" rows="4"></textarea></div></div>
                        @endforeach
                    </div>
                    <span class="hint">{{ __('admin.settings.visitor_briefing_hint') }}</span>
                </fieldset>

                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm sm:col-span-2">
                    <dt class="text-muted">{{ __('admin.settings.languages') }}</dt><dd class="font-semibold uppercase">{{ implode(' · ', $locales) }} <span class="font-normal text-muted normal-case">({{ __('admin.settings.default') }}: {{ strtoupper((string) setting('default_locale')) }})</span></dd>
                    <dt class="text-muted">{{ __('admin.settings.timezone') }}</dt><dd class="font-semibold">{{ setting('timezone', 'Europe/Athens') }}</dd>
                </dl>
                <p class="hint sm:col-span-2">{{ __('admin.settings.company_pack_hint') }}</p>
                <div class="sm:col-span-2"><button class="btn-dark" wire:loading.attr="disabled" wire:target="saveCompany">{{ __('admin.common.save') }}</button></div>
            </form>
        </section>

        {{-- Branding --}}
        <section class="card lg:col-span-2" id="branding" aria-labelledby="branding-title">
            <h2 id="branding-title" class="text-xl">{{ __('admin.settings.branding') }}</h2>
            <p class="mt-1 max-w-3xl text-ink/75">{{ __('admin.settings.branding_lead') }}</p>

            <div class="mt-4 grid gap-6 lg:grid-cols-3">
                {{-- Logo (light theme) --}}
                <div>
                    <h3 class="text-base">{{ __('admin.logo.title') }}</h3>
                    <p class="text-sm text-ink/75">{{ __('admin.logo.lead') }}</p>
                    <div class="mt-3 flex h-20 items-center justify-center rounded-xl border border-line bg-white px-4">
                        @if ($logoUrl)<img src="{{ $logoUrl }}" alt="" class="max-h-14 max-w-full object-contain">@else<span class="text-sm text-neutral-500">{{ __('admin.logo.none') }}</span>@endif
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <input type="file" wire:model="logoFile" accept=".svg,.png,.jpg,.jpeg,.webp" class="field max-w-full py-2 text-sm" aria-label="{{ __('admin.logo.title') }}">
                        <button type="button" class="btn btn-sm" wire:click="upload('logo')" wire:loading.attr="disabled" wire:target="logoFile,upload">{{ __('admin.logo.upload') }}</button>
                    </div>
                    @error('logoFile')<span class="hint !text-bad">{{ $message }}</span>@enderror
                    @if ($logoUrl)
                        <button type="button" class="mt-2 text-sm font-bold text-bad underline" wire:click="remove('logo')" wire:confirm="{{ __('admin.logo.confirm_remove') }}">{{ __('admin.logo.remove') }}</button>
                    @endif
                </div>

                {{-- Logo for the dark theme --}}
                <div>
                    <h3 class="text-base">{{ __('admin.logo_dark.title') }}</h3>
                    <p class="text-sm text-ink/75">{{ __('admin.logo_dark.lead') }}</p>
                    <div class="mt-3 flex h-20 items-center justify-center rounded-xl border border-white/10 bg-[#1e1820] px-4">
                        @if ($logoDarkUrl)<img src="{{ $logoDarkUrl }}" alt="" class="max-h-14 max-w-full object-contain">
                        @elseif ($logoUrl)<img src="{{ $logoUrl }}" alt="" class="max-h-14 max-w-full object-contain opacity-80"><span class="sr-only">{{ __('admin.logo_dark.falls_back') }}</span>
                        @else<span class="text-sm text-neutral-400">{{ __('admin.logo_dark.none') }}</span>@endif
                    </div>
                    @if (! $logoDarkUrl && $logoUrl)<p class="mt-1 text-xs text-muted">{{ __('admin.logo_dark.falls_back') }}</p>@endif
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <input type="file" wire:model="logoDarkFile" accept=".svg,.png,.jpg,.jpeg,.webp" class="field max-w-full py-2 text-sm" aria-label="{{ __('admin.logo_dark.title') }}">
                        <button type="button" class="btn btn-sm" wire:click="upload('logo_dark')" wire:loading.attr="disabled" wire:target="logoDarkFile,upload">{{ __('admin.logo.upload') }}</button>
                    </div>
                    @error('logoDarkFile')<span class="hint !text-bad">{{ $message }}</span>@enderror
                    @if ($logoDarkUrl)
                        <button type="button" class="mt-2 text-sm font-bold text-bad underline" wire:click="remove('logo_dark')" wire:confirm="{{ __('admin.logo_dark.confirm_remove') }}">{{ __('admin.logo_dark.remove') }}</button>
                    @endif
                </div>

                {{-- Favicon --}}
                <div>
                    <h3 class="text-base">{{ __('admin.favicon.title') }}</h3>
                    <p class="text-sm text-ink/75">{{ __('admin.favicon.lead') }}</p>
                    <div class="mt-3 flex h-20 items-center gap-3">
                        @if ($faviconUrl)
                            <span class="flex size-12 items-center justify-center rounded-lg border border-line bg-white"><img src="{{ $faviconUrl }}" alt="" class="size-8"></span>
                            <span class="flex size-12 items-center justify-center rounded-lg bg-[#202124]"><img src="{{ $faviconUrl }}" alt="" class="size-8"></span>
                        @else<span class="text-sm text-muted">{{ __('admin.favicon.none') }}</span>@endif
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <input type="file" wire:model="faviconFile" accept=".ico,.png,.svg" class="field max-w-full py-2 text-sm" aria-label="{{ __('admin.favicon.title') }}">
                        <button type="button" class="btn btn-sm" wire:click="upload('favicon')" wire:loading.attr="disabled" wire:target="faviconFile,upload">{{ __('admin.logo.upload') }}</button>
                    </div>
                    @error('faviconFile')<span class="hint !text-bad">{{ $message }}</span>@enderror
                    @if ($faviconUrl)
                        <button type="button" class="mt-2 text-sm font-bold text-bad underline" wire:click="remove('favicon')">{{ __('admin.favicon.remove') }}</button>
                    @endif
                </div>
            </div>
            <p class="hint mt-4">{{ __('admin.settings.branding_hint') }}</p>
        </section>

        {{-- Email --}}
        <section class="card self-start" id="email" aria-labelledby="email-title">
            <h2 id="email-title" class="text-xl">{{ __('admin.mail.title') }}</h2>
            <p class="mt-1 text-ink/75">{{ __('admin.mail.lead') }}</p>
            <dl class="mt-4 grid grid-cols-[8rem_1fr] gap-y-1 text-sm">
                <dt class="text-muted">{{ __('admin.mail.mailer') }}</dt><dd class="font-semibold">{{ $mail->mailer() }}</dd>
                <dt class="text-muted">{{ __('admin.mail.sender') }}</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $mail->from() ?? '—' }}</dd>
                <dt class="text-muted">{{ __('admin.mail.status') }}</dt>
                <dd @class(['font-semibold', 'text-ok' => $mail->canSend(), 'text-warn' => ! $mail->canSend()])>{{ $mail->canSend() ? __('admin.mail.on') : ($mail->configured() ? __('admin.mail.off') : __('admin.mail.not_configured')) }}</dd>
            </dl>
            @error('mail')<p class="mt-3 rounded-xl border border-bad/30 bg-bad/10 p-3 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>@enderror
            @if (! $mail->configured())
                <p class="mt-3 rounded-xl bg-soft/70 p-3 text-sm">{{ __('admin.mail.setup_hint') }}</p>
            @else
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm" wire:click="sendTestMail" wire:loading.attr="disabled" wire:target="sendTestMail">{!! icon_svg('bx-send', 'size-4') !!}{{ __('admin.mail.test') }}</button>
                    <button type="button" class="{{ $mail->enabled() ? 'btn' : 'btn-primary' }} btn-sm" wire:click="toggleMail"
                        @if (! $mail->enabled()) wire:confirm="{{ __('admin.mail.confirm_enable') }}" @endif>{{ $mail->enabled() ? __('admin.mail.disable') : __('admin.mail.enable') }}</button>
                </div>
                <p class="hint">{{ __('admin.mail.hint') }}</p>
            @endif
        </section>

        {{-- System check --}}
        <section class="card self-start" id="system" aria-labelledby="system-title">
            <h2 id="system-title" class="text-xl">{{ __('admin.system.title') }}</h2>
            <p class="mt-1 text-ink/75">{{ __('admin.system.lead') }}</p>
            <ul class="mt-4 grid gap-x-6 gap-y-1">
                @foreach ($system as $row)
                    <li class="flex items-start gap-2 py-1">
                        <span @class(['mt-0.5 shrink-0', 'text-ok' => $row['ok'], 'text-warn' => ! $row['ok'] && ($row['optional'] ?? false), 'text-bad' => ! $row['ok'] && ! ($row['optional'] ?? false)])>{!! icon_svg($row['ok'] ? 'bx-check-circle' : 'bx-error-circle', 'size-5') !!}</span>
                        <span><span class="font-semibold">{{ $row['label'] }}</span>@if ($row['detail'])<span class="block text-sm text-ink/70 [overflow-wrap:anywhere]">{{ $row['detail'] }}</span>@endif</span>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- The company's other apps that may show notices here --}}
        <livewire:admin.connected-apps />

        {{-- Company pack --}}
        @if ($canInstallPack)
            <section class="card lg:col-span-2" id="pack" aria-labelledby="pack-title">
                <h2 id="pack-title" class="text-xl">{{ __('admin.settings.pack') }}</h2>
                <p class="mt-1 max-w-3xl text-ink/75">{{ __('admin.settings.pack_lead') }}</p>
                <p class="mt-2 text-sm"><span class="text-muted">{{ __('admin.settings.pack_current') }}:</span> <b>{{ setting('pack.slug') }}</b> v{{ setting('pack.version') }} · {{ local_dt(setting('pack.installed_at')) }}</p>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <input type="file" wire:model="packFile" accept=".zip" class="field max-w-xs py-2 text-sm" aria-label="{{ __('admin.settings.pack') }}">
                    <button type="button" class="btn btn-sm" wire:click="installPack" wire:loading.attr="disabled" wire:target="packFile,installPack">{!! icon_svg('bx-upload', 'size-4') !!}{{ __('admin.settings.pack_install') }}</button>
                    <span class="text-sm text-muted" wire:loading wire:target="installPack">{{ __('admin.common.working') }}</span>
                </div>
                @error('packFile')<span class="hint !text-bad">{{ $message }}</span>@enderror

                @if ($packSummary)
                    <p class="mt-3 flex items-start gap-2 rounded-xl border border-ok/30 bg-ok/10 p-3 text-sm font-semibold text-ok" role="status">{!! icon_svg('bx-check-circle', 'size-5 shrink-0') !!}<span>{{ $packSummary }}</span></p>
                @endif
                @if ($packErrors)
                    <div class="mt-3 rounded-xl border border-bad/30 bg-bad/10 p-3 text-sm text-bad" role="alert">
                        <p class="font-bold">{{ __('admin.settings.pack_problems') }}</p>
                        <ul class="mt-1 list-disc space-y-0.5 ps-5">@foreach ($packErrors as $problem)<li>{{ $problem }}</li>@endforeach</ul>
                    </div>
                @endif
                <p class="hint">{{ __('admin.settings.pack_hint') }}</p>
            </section>
        @endif
    </div>
</x-admin.page>
