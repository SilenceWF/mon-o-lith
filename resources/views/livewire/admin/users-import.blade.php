<x-admin.page :title="__('admin.import.title')" :lead="__('admin.import.lead')">
    <div class="mb-4">
        <a href="{{ route('admin.users') }}" wire:navigate class="btn-ghost btn-sm">{!! icon_svg('bx-left-arrow-alt', 'size-4') !!}{{ __('admin.users.title') }}</a>
    </div>

    <div class="grid gap-5 lg:grid-cols-5">
        <section class="card lg:col-span-3" aria-labelledby="imp-step1">
            <h2 id="imp-step1" class="text-xl">1. {{ __('admin.import.step_upload') }}</h2>
            <label for="imp-file" class="mt-4 flex min-h-32 cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-line bg-soft/50 p-6 text-center transition hover:border-brand">
                {!! icon_svg('bx-spreadsheet', 'size-8 text-muted') !!}
                <span class="font-bold">{{ $file ? $file->getClientOriginalName() : __('directory.import.choose') }}</span>
                <span class="text-sm text-ink/70">.xlsx · .xls · .csv</span>
                <input id="imp-file" type="file" wire:model="file" accept=".xlsx,.xls,.csv,.txt" class="sr-only">
            </label>
            <div wire:loading wire:target="file" class="mt-3 text-sm font-semibold text-ink/70">{{ __('directory.import.reading') }}</div>
            <x-directory.error for="file" />

            <div class="mt-5">
                <a href="{{ route('admin.users.import.template') }}" class="btn btn-sm">{!! icon_svg('bx-download', 'size-4') !!}{{ __('admin.import.template') }}</a>
            </div>

            <h3 class="mt-6 text-base">{{ __('admin.import.column') }}</h3>
            <dl class="mt-2 divide-y divide-line/60 text-sm">
                @foreach (__('admin.import.columns') as $column => $meaning)
                    <div class="grid gap-1 py-2 sm:grid-cols-3"><dt class="font-extrabold"><code>{{ $column }}</code></dt><dd class="text-ink/80 sm:col-span-2">{{ $meaning }}</dd></div>
                @endforeach
            </dl>
        </section>

        <section class="card lg:col-span-2" aria-labelledby="imp-step2" aria-live="polite">
            <h2 id="imp-step2" class="text-xl">2. {{ __('admin.import.step_review') }}</h2>
            @if ($review === null)
                <p class="mt-4 text-ink/70">{{ __('admin.import.nothing_yet') }}</p>
            @else
                <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div class="kpi"><b>{{ $review['rows'] }}</b><span>{{ __('admin.import.rows') }}</span></div>
                    <div class="kpi"><b>{{ count($review['new']) }}</b><span>{{ __('admin.import.new') }}</span></div>
                    <div class="kpi"><b>{{ count($review['update']) }}</b><span>{{ __('admin.import.existing') }}</span></div>
                </div>

                @if ($review['errors'])
                    <div class="mt-4 rounded-2xl border border-bad/30 bg-bad/10 p-4 text-sm font-semibold text-bad" role="alert">
                        <p class="mb-2">{{ __('admin.import.fix_first') }}</p>
                        <ul class="list-disc space-y-1 ps-5">
                            @foreach (array_slice($review['errors'], 0, 50) as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                        @if (count($review['errors']) > 50)<p class="mt-2">+{{ count($review['errors']) - 50 }}</p>@endif
                    </div>
                @else
                    @foreach (['new' => 'admin.import.new', 'update' => 'admin.import.existing'] as $key => $label)
                        @if ($review[$key])
                            <details class="mt-3 text-sm" @if ($loop->first) open @endif>
                                <summary class="cursor-pointer font-extrabold">{{ __($label) }} ({{ count($review[$key]) }})</summary>
                                <p class="mt-1 text-ink/80">{{ implode(', ', array_slice($review[$key], 0, 60)) }}@if (count($review[$key]) > 60) …@endif</p>
                            </details>
                        @endif
                    @endforeach
                    <button type="button" class="btn-primary mt-5 w-full" wire:click="apply" wire:loading.attr="disabled" wire:target="apply">{!! icon_svg('bx-check', 'size-5') !!}{{ __('admin.import.apply') }}</button>
                    <p class="mt-2 text-sm text-ink/70">{{ __('admin.import.apply_hint') }}</p>
                @endif
            @endif
        </section>
    </div>
</x-admin.page>
