{{-- For people who run the Hub: shown on every page while the scheduler is not running, because reminders, alerts and data clean-up wait on it. --}}
@php($schedulerStatus = \Illuminate\Support\Facades\Cache::remember('health:banner', 30, fn () => app(\App\Services\Health\SchedulerHealth::class)->status()))
@if ($schedulerStatus !== 'ok')
    <div class="glass mb-4 flex flex-wrap items-center gap-3 !rounded-2xl !border-warn px-4 py-3" role="alert">
        <span class="text-warn">{!! icon_svg('bx-error', 'size-6') !!}</span>
        <p class="min-w-0 flex-1 font-semibold">{{ __('admin.health.banner.'.$schedulerStatus) }}</p>
        <a href="{{ route('admin.health') }}" wire:navigate class="btn btn-sm">{{ __('admin.health.banner.open') }}</a>
    </div>
@endif
