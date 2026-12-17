@if (count(ui_locales()) > 1)
    <form method="POST" action="{{ route('locale') }}" class="flex items-center rounded-xl bg-soft/70 p-1 text-xs font-bold">
        @csrf
        @foreach (ui_locales() as $l)
            <button name="locale" value="{{ $l }}" @class(['min-h-8 min-w-8 rounded-lg px-2 uppercase', 'bg-surface text-ink shadow-sm' => app()->getLocale() === $l, 'text-muted hover:text-ink' => app()->getLocale() !== $l])
                lang="{{ $l }}" aria-label="{{ strtoupper($l) }}, {{ $l === 'el' ? 'Ελληνικά' : 'English' }}" @if (app()->getLocale() === $l) aria-current="true" @endif>{{ $l }}</button>
        @endforeach
    </form>
@endif
