@extends('layouts.guest', ['title' => __('demo.closed_title'), 'bare' => true])

@section('content')
<div class="card mx-auto max-w-xl !p-6 sm:!p-10">
    <h1 class="text-3xl">{{ __('demo.closed_title') }}</h1>
    <p class="mt-4 text-lg">{{ __('demo.closed') }}</p>
    <a href="{{ route('home') }}" class="btn-primary mt-6">{{ __('demo.back') }}</a>
</div>
@endsection
