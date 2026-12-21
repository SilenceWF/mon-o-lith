<x-admin.page :title="__('admin.backups.title')" :lead="__('admin.backups.lead')">
    {{-- State --}}
    @php($fresh = $age !== null && $age <= $stale)
    <section @class(['glass flex flex-wrap items-center gap-4 !rounded-2xl p-5', '!border-warn' => ! $fresh]) aria-labelledby="bk-state">
        <span @class(['flex size-14 shrink-0 items-center justify-center rounded-2xl', 'bg-ok/15 text-ok' => $fresh, 'bg-warn/15 text-warn' => ! $fresh])>{!! icon_svg($fresh ? 'bx-check-circle' : 'bx-error', 'size-8') !!}</span>
        <div class="min-w-0 flex-1">
            <h2 id="bk-state" class="text-xl font-extrabold">
                @if ($age === null){{ __('admin.backups.none') }}
                @elseif ($fresh){{ __('admin.backups.fresh', ['when' => \Illuminate\Support\Carbon::now()->subDays($age)->diffForHumans()]) }}
                @else{{ __('admin.backups.old', ['days' => (int) floor($age)]) }}@endif
            </h2>
            <p class="text-ink/80">
                {{ $enabled ? __('admin.backups.nightly') : __('admin.backups.not_nightly') }}
                · {{ $encrypts ? __('admin.backups.encrypted') : __('admin.backups.plain') }}
                @if ($copyTo) · {{ __('admin.backups.copy', ['to' => $copyTo]) }}@endif
            </p>
            @if ($last && ! ($last['ok'] ?? true) && ! empty($last['error']))<p class="mt-1 font-semibold text-bad">{{ __('admin.backups.last_failed') }} {{ $last['error'] }}</p>@endif
            @if (! $encrypts)<p class="mt-1 text-sm font-semibold text-warn">{{ $canEncrypt ? __('admin.backups.advice_password') : __('admin.backups.no_aes') }}</p>@endif
        </div>
        <button type="button" class="btn-primary" wire:click="runNow" wire:loading.attr="disabled" wire:target="runNow">{!! icon_svg('bx-archive', 'size-5') !!}<span wire:loading.remove wire:target="runNow">{{ __('admin.backups.run') }}</span><span wire:loading wire:target="runNow">{{ __('admin.backups.running') }}</span></button>
    </section>
    @if ($error)<p class="mt-3 rounded-xl bg-bad/10 p-3 font-semibold text-bad" role="alert">{{ $error }}</p>@endif

    {{-- The files --}}
    <section class="mt-6" aria-labelledby="bk-files">
        <h2 id="bk-files" class="eyebrow mb-2">{{ __('admin.backups.files') }} · {{ count($files) }} <span class="font-normal normal-case text-ink/70">({{ __('admin.backups.keeps', ['keep' => $keep]) }})</span></h2>
        <ul class="space-y-2">
            @forelse ($files as $f)
                <li wire:key="bk-{{ $f['name'] }}" class="glass flex flex-wrap items-center gap-x-4 gap-y-1 !rounded-2xl px-4 py-3">
                    <div class="min-w-0 flex-1 basis-56">
                        <p class="font-bold">{{ local_dt(\Illuminate\Support\Carbon::createFromTimestampUTC($f['at']), 'd/m/Y H:i') }}
                            <span class="tag ms-1">{{ $f['encrypted'] ? __('admin.backups.tag_encrypted') : __('admin.backups.tag_plain') }}</span></p>
                        <p class="truncate text-sm text-ink/70"><code>{{ $f['name'] }}</code> · {{ $f['size'] >= 1048576 ? round($f['size'] / 1048576, 1).' MB' : max(1, round($f['size'] / 1024)).' KB' }}</p>
                    </div>
                    <a class="btn btn-sm" href="{{ route('admin.backups.download', $f['name']) }}">{!! icon_svg('bx-download', 'size-4') !!}{{ __('admin.backups.download') }}</a>
                </li>
            @empty
                <li class="glass !rounded-2xl p-5 text-center text-ink/70">{{ __('admin.backups.no_files') }}</li>
            @endforelse
        </ul>
        <p class="mt-2 text-sm text-ink/70">{{ __('admin.backups.where', ['dir' => $dir]) }}</p>
    </section>

    {{-- Restore --}}
    <section class="glass mt-8 !rounded-2xl p-5" aria-labelledby="bk-restore">
        <h2 id="bk-restore" class="text-lg font-extrabold">{{ __('admin.backups.restore') }}</h2>
        <p class="mt-1 text-ink/80">{{ __('admin.backups.restore_lead') }}</p>
        <pre class="mt-2 overflow-x-auto rounded-xl bg-soft/70 p-3 text-sm"><code>php artisan hub:restore {{ $files[array_key_first($files)]['name'] ?? 'hub-backup-….zip' }} --dry-run
php artisan hub:restore {{ $files[array_key_first($files)]['name'] ?? 'hub-backup-….zip' }}</code></pre>
        <p class="mt-2 text-sm text-ink/70">{{ __('admin.backups.drill') }}</p>
    </section>
</x-admin.page>
