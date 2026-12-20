@extends('layouts.app')

@section('content')
    @php($company = setting('company.legal_name') ?: setting('company.name', config('app.product')))
    @php($contact = loc(setting('company.privacy_contact')) ?: setting('company.contact_email'))
    <div class="mx-auto max-w-4xl">
        <p class="eyebrow !text-ink/70">{{ __('privacy.notice.eyebrow') }}</p>
        <h1 class="mt-1 text-3xl sm:text-4xl">{{ __('privacy.notice.title') }}</h1>
        <p class="mt-2 text-ink/80">{{ __('privacy.notice.lead', ['company' => $company]) }}</p>

        <section class="glass mt-6 !rounded-2xl p-5" aria-labelledby="pn-who">
            <h2 id="pn-who" class="text-xl font-extrabold">{{ __('privacy.notice.who') }}</h2>
            <p class="mt-1">{{ __('privacy.notice.who_text', ['company' => $company]) }}</p>
            @if ($contact)<p class="mt-2 font-semibold">{{ __('privacy.notice.contact') }}: {{ $contact }}</p>@endif
        </section>

        <section class="mt-6" aria-labelledby="pn-what">
            <h2 id="pn-what" class="text-xl font-extrabold">{{ __('privacy.notice.what') }}</h2>
            <div class="mt-3 space-y-3">
                @foreach ($rows as $r)
                    <article class="glass !rounded-2xl p-4">
                        <h3 class="font-extrabold">{{ __('privacy.inventory.'.$r['key'].'.name') }}</h3>
                        <dl class="mt-1 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[9rem_1fr]">
                            <dt class="font-bold text-ink/70">{{ __('privacy.cols.what') }}</dt><dd>{{ $r['what'] }}</dd>
                            <dt class="font-bold text-ink/70">{{ __('privacy.cols.why') }}</dt><dd>{{ $r['why'] }}</dd>
                            <dt class="font-bold text-ink/70">{{ __('privacy.cols.basis') }}</dt><dd>{{ $r['basis'] }}</dd>
                            <dt class="font-bold text-ink/70">{{ __('privacy.cols.retention') }}</dt><dd>{{ $r['retention'] }}</dd>
                        </dl>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="glass mt-6 !rounded-2xl p-5" aria-labelledby="pn-rights">
            <h2 id="pn-rights" class="text-xl font-extrabold">{{ __('privacy.notice.rights') }}</h2>
            <ul class="mt-2 list-disc space-y-1 ps-5">
                @foreach (['access', 'correct', 'erase', 'object', 'complain'] as $k)<li>{{ __('privacy.notice.right_'.$k) }}</li>@endforeach
            </ul>
            @auth
                <a href="{{ route('privacy.mine') }}" class="btn-primary mt-4 inline-flex">{!! icon_svg('bx-download', 'size-5') !!}{{ __('privacy.mine.button') }}</a>
                <p class="mt-2 text-sm text-ink/70">{{ __('privacy.mine.hint') }}</p>
            @endauth
            <p class="mt-4 text-sm text-ink/80">{{ __('privacy.notice.no_selling') }}</p>
        </section>
    </div>
@endsection
