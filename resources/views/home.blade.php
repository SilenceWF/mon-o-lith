@extends('layouts.app')

@section('content')
    @php($me = auth()->user())
    @php($tiles = \App\Models\HubApp::enabled()->orderBy('sort_order')->get()->filter(fn ($t) => $t->visibleTo($me)))
    <h1 class="text-3xl sm:text-4xl">{{ $me ? $me->name : (setting('company.hub_name') ? loc(setting('company.hub_name')) : setting('company.name', config('app.product'))) }}</h1>
    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($tiles as $tile)
            <a href="{{ $tile->href() ?? '#' }}" @class(['tile' => $tile->kind !== 'soon', 'tile-soon' => $tile->kind === 'soon']) @if ($tile->kind === 'link' && $tile->open_in === 'blank') target="_blank" rel="noopener" @endif>
                {!! icon_svg($tile->icon, 'size-8') !!}
                <span class="text-lg font-extrabold">{{ $tile->label() }}</span>
            </a>
        @endforeach
    </div>
@endsection
