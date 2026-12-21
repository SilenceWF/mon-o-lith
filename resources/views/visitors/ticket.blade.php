{{-- A visitor sees a clean page (logo, language, the ticket). Signed-in people, the front desk above all, keep the app around it. --}}
@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')

@section('content')
    @php
        $company = setting('company.name', config('app.product'));
        $status = $visitor->status();
    @endphp
    <div class="mx-auto max-w-xl">
        @if (session('status'))
            <p class="glass mb-4 !rounded-2xl p-3 font-semibold text-ok" role="status">{{ session('status') }}</p>
        @endif

        @if ($desk)
            {{-- The front desk, signed in: the visitor card. --}}
            <p class="eyebrow !text-ink/70">{{ __('visitors.ticket.desk_eyebrow') }}</p>
            <h1 class="mt-1 text-3xl sm:text-4xl">{{ $visitor->name }}</h1>
            <p class="mt-1 text-ink/80">{{ collect([$visitor->company, $visitor->purpose])->filter()->implode(' · ') }}</p>
            <section class="glass mt-5 !rounded-2xl p-5" aria-label="{{ __('visitors.ticket.desk_eyebrow') }}">
                <p class="flex flex-wrap items-center gap-2">
                    <span @class(['tag', '!bg-ok/15 !text-ok' => $status === 'arrived', '!bg-bad/15 !text-bad' => $status === 'cancelled'])>{{ __('visitors.status.'.$status) }}</span>
                    <span class="font-semibold">{{ $when }}@if ($visitor->expected_time) · {{ $visitor->expected_time }}@endif</span>
                    @unless ($isToday)<span class="tag !bg-warn/15 !text-warn">{{ __('visitors.ticket.not_today') }}</span>@endunless
                </p>
                <dl class="mt-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[8rem_1fr]">
                    @if ($briefingStatus !== 'none')<dt class="font-bold text-ink/70">{{ __('visitors.briefing.title') }}</dt><dd>{{ __('visitors.briefing.tag_'.($briefingStatus === 'missing' ? 'no' : ($briefingStatus === 'old' ? 'old' : 'ok'))) }}@if ($visitor->briefing_via) · {{ __('visitors.briefing.via_'.$visitor->briefing_via) }}@endif</dd>@endif
                    @if ($visitor->host)<dt class="font-bold text-ink/70">{{ __('visitors.fields.host') }}</dt><dd>{{ $visitor->host->name }}</dd>@endif
                    @if ($visitor->plate)<dt class="font-bold text-ink/70">{{ __('visitors.fields.plate') }}</dt><dd>{{ $visitor->plate }}</dd>@endif
                    @if ($visitor->phone)<dt class="font-bold text-ink/70">{{ __('visitors.fields.phone') }}</dt><dd>{{ $visitor->phone }}</dd>@endif
                    @if ($visitor->notes)<dt class="font-bold text-ink/70">{{ __('visitors.fields.notes') }}</dt><dd>{{ $visitor->notes }}</dd>@endif
                    @if ($visitor->arrived_at)<dt class="font-bold text-ink/70">{{ __('visitors.ticket.arrived') }}</dt><dd>{{ local_dt($visitor->arrived_at, 'H:i') }}</dd>@endif
                </dl>
                <div class="mt-5 flex flex-wrap items-center gap-2">
                    @if ($status === 'expected')
                        <form method="POST" action="{{ route('visitors.ticket.arrived', $visitor->token) }}">@csrf
                            <button class="btn-primary">{!! icon_svg('bx-log-in', 'size-5') !!}{{ __('visitors.btn_arrived') }}</button>
                        </form>
                    @endif
                    <a class="btn-ghost" href="{{ route('visitors.desk', ['day' => $visitor->expected_on->format('Y-m-d')]) }}" wire:navigate>{{ __('visitors.ticket.open_desk') }}</a>
                </div>
            </section>
        @else
            {{-- The visitor (or the host previewing): what to show and where to go. --}}
            <p class="eyebrow !text-ink/70">{{ __('visitors.ticket.eyebrow', ['company' => $company]) }}</p>
            <h1 class="mt-1 text-3xl sm:text-4xl">{{ $visitor->name }}</h1>

            @if ($state === 'cancelled')
                <p class="glass mt-5 !rounded-2xl p-5 font-semibold" role="status">{{ __('visitors.ticket.cancelled') }}</p>
            @elseif ($state === 'expired')
                <p class="glass mt-5 !rounded-2xl p-5 font-semibold" role="status">{{ __('visitors.ticket.expired') }}</p>
            @else
                <section class="glass mt-5 !rounded-2xl p-5" aria-label="{{ __('visitors.ticket.title') }}">
                    <p class="text-lg font-extrabold capitalize">{{ $when }}@if ($visitor->expected_time) · {{ $visitor->expected_time }}@endif</p>
                    @if ($first && $visitor->pass_until)<p class="mt-0.5 font-semibold">{{ __('visitors.badges.valid_range', ['from' => \Carbon\Carbon::parse($first)->locale(app()->getLocale())->isoFormat('D MMM'), 'until' => $visitor->pass_until->locale(app()->getLocale())->isoFormat('D MMM')]) }}</p>@endif
                    @if ($visitor->host)<p class="mt-0.5 text-ink/80">{{ __('visitors.ticket.visiting', ['host' => $visitor->host->name]) }}</p>@endif
                    @if ($status === 'arrived')
                        <p class="mt-3 font-semibold text-ok" role="status">{{ __('visitors.ticket.checked_in') }}</p>
                    @else
                        <p class="mt-3 text-ink/85">{{ __('visitors.ticket.show') }}</p>
                        @if ($qr)
                            <div class="mx-auto mt-3 w-64 max-w-full rounded-xl bg-white p-2 [&_svg]:h-auto [&_svg]:w-full">{!! $qr !!}</div>
                        @endif
                        <p class="mt-3 text-center text-ink/80">{{ __('visitors.ticket.code') }}</p>
                        <p class="text-center text-3xl font-extrabold tracking-widest" translate="no">{{ $visitor->codeLabel() }}</p>
                    @endif
                </section>
                @if (filled($address) || filled($info))
                    <section class="glass mt-4 !rounded-2xl p-5" aria-labelledby="tk-where">
                        <h2 id="tk-where" class="text-lg font-extrabold">{{ __('visitors.ticket.where') }}</h2>
                        @if (filled($address))<p class="mt-1 whitespace-pre-line">{{ $address }}</p>@endif
                        @if (filled($info))<p class="mt-2 whitespace-pre-line text-ink/85">{{ $info }}</p>@endif
                    </section>
                @endif
            @endif
            @if ($state === 'valid' && $briefingStatus !== 'none')
                <section class="glass mt-4 !rounded-2xl p-5" aria-labelledby="tk-brief">
                    <h2 id="tk-brief" class="text-lg font-extrabold">{{ __('visitors.briefing.title') }}</h2>
                    <p class="mt-1 whitespace-pre-line">{{ $briefing }}</p>
                    @if ($briefingStatus === 'read')
                        <p class="mt-3 flex items-center gap-1.5 font-semibold text-ok">{!! icon_svg('bx-check-circle', 'size-5') !!}{{ __('visitors.briefing.thanks', ['when' => local_dt($visitor->briefing_ack_at, 'd/m/Y H:i')]) }}</p>
                    @else
                        @if ($briefingStatus === 'old')<p class="mt-2 font-semibold text-warn">{{ __('visitors.briefing.old') }}</p>@endif
                        <form method="POST" action="{{ route('visitors.ticket.briefing', $visitor->token) }}" class="mt-3">@csrf<button class="btn-primary">{!! icon_svg('bx-check', 'size-5') !!}{{ __('visitors.briefing.read') }}</button></form>
                    @endif
                </section>
            @endif
            <p class="mt-5 text-sm text-ink/70">{{ __('visitors.ticket.privacy') }} <a class="underline" href="{{ route('privacy') }}">{{ __('privacy.notice.eyebrow') }}</a></p>
        @endif
    </div>
@endsection
