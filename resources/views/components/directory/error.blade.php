@props(['for'])
@error($for)
    <p class="mt-1 text-sm font-semibold text-bad" role="alert">{{ $message }}</p>
@enderror
