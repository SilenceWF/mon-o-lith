@props(['paginator'])
@if ($paginator->total() > 0)
    <nav class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm" aria-label="{{ __('directory.pager.label') }}">
        <span class="text-ink/70">{{ __('directory.pager.range', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</span>
        @if ($paginator->hasPages())
            <div class="flex gap-2">
                <button type="button" class="btn btn-sm" wire:click="previousPage" @disabled($paginator->onFirstPage())>{{ __('directory.pager.previous') }}</button>
                <button type="button" class="btn btn-sm" wire:click="nextPage" @disabled(! $paginator->hasMorePages())>{{ __('directory.pager.next') }}</button>
            </div>
        @endif
    </nav>
@endif
