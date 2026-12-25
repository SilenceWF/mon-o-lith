{{-- Only on a public demo (HUB_DEMO_PUBLIC): what this is, and whose eyes to see it with. --}}
@php($who = auth()->user() ? \Illuminate\Support\Str::before(auth()->user()->email, '@') : 'guest')
<section class="glass mb-4 flex flex-wrap items-center gap-x-4 gap-y-3 !rounded-2xl px-4 py-3" aria-label="{{ __('demo.label') }}">
    <p class="min-w-64 flex-1 font-semibold">{{ __('demo.what') }}</p>
    <form method="POST" action="{{ route('demo.become') }}" class="-mx-4 flex max-w-[calc(100%+2rem)] items-center gap-1.5 overflow-x-auto px-4 sm:mx-0 sm:max-w-full sm:flex-wrap sm:px-0">
        @csrf
        <span class="me-1 shrink-0 text-sm text-muted">{{ __('demo.as') }}</span>
        @foreach (['guest', ...\App\Support\PublicDemo::PEOPLE] as $person)
            <button name="who" value="{{ $person }}" @class(['btn-sm shrink-0', 'btn-dark' => $who === $person, 'btn' => $who !== $person]) @if ($who === $person) aria-current="true" @endif>{{ __('demo.people.'.$person) }}</button>
        @endforeach
    </form>
    <form method="POST" action="{{ route('demo.restart') }}">
        @csrf
        <button class="btn btn-sm">{!! icon_svg('bx-refresh', 'size-4') !!}{{ __('demo.restart') }}</button>
    </form>
</section>
