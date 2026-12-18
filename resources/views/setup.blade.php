@extends('layouts.guest', ['title' => __('pack.setup.title')])

@section('content')
<div class="mx-auto max-w-2xl">
    <div class="card !p-8 sm:!p-10">
        <p class="eyebrow">{{ config('app.product') }}</p>
        <h1 class="mt-2 text-4xl">{{ __('pack.setup.title') }}</h1>
        <p class="mt-3 text-lg text-muted">{{ __('pack.setup.lead') }}</p>
        <div class="mt-6">@include('partials.flash')</div>

        <form method="POST" action="{{ route('setup.install') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="label" for="token">{{ __('pack.setup.token') }}</label>
                <input class="field" id="token" type="text" name="token" value="{{ old('token') }}" required autocomplete="off" autocapitalize="none" spellcheck="false">
                <span class="hint">{{ __('pack.setup.token_hint') }}</span>
            </div>

            <div class="rounded-2xl border border-line p-6">
                <h2 class="text-xl">{{ __('pack.setup.upload_title') }}</h2>
                <p class="mt-1 text-muted">{{ __('pack.setup.upload_lead') }}</p>
                <input type="file" name="pack" accept=".zip" class="field mt-4 py-2">
                <button class="btn-primary mt-4">{!! icon_svg('bx-upload', 'size-5') !!}{{ __('pack.setup.upload') }}</button>
            </div>

            @if ($hasDemo)
                <div class="rounded-2xl border border-line p-6">
                    <h2 class="text-xl">{{ __('pack.setup.demo_title') }}</h2>
                    <p class="mt-1 text-muted">{{ __('pack.setup.demo_lead') }}</p>
                    <button class="btn mt-4" name="demo" value="1" formnovalidate>{!! icon_svg('bx-play', 'size-5') !!}{{ __('pack.setup.demo') }}</button>
                </div>
            @endif
        </form>
        <p class="mt-6 text-sm text-muted">{{ __('pack.setup.cli') }} <code class="rounded bg-soft px-1.5 py-0.5">php artisan pack:install packs/&lt;folder&gt;</code></p>
    </div>
</div>
@endsection
