{{-- "Sign in on demand": opened by the Sign in button, by pages that need an account, and when a session ends mid-use. --}}
<div x-data="{ open: false, here: '' }" x-cloak @hub:signin.window="here = location.pathname + location.search; open = true" @keydown.escape.window="open = false"
    x-show="open" class="fixed inset-0 z-[60] flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-label="{{ __('ui.auth.title') }}">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" @click="open = false" x-transition.opacity></div>
    <div class="glass-strong relative w-full max-w-md !rounded-3xl p-6 sm:p-8" x-show="open" x-transition.scale.origin.bottom.opacity>
        <button type="button" class="icon-btn absolute end-3 top-3" @click="open = false" aria-label="{{ __('ui.close') }}">{!! icon_svg('bx-x', 'size-5') !!}</button>
        <span class="avatar !size-12">{!! icon_svg('bx-lock-alt', 'size-6') !!}</span>
        <h2 class="mt-4 text-2xl">{{ __('ui.auth.title') }}</h2>
        <p class="mt-1 text-muted">{{ __('ui.auth.needed') }}</p>

        @if (filled(config('services.microsoft.client_id')))
            <a :href="@js(route('auth.microsoft')) + '?return=' + encodeURIComponent(here)" class="btn-dark mt-6 min-h-13 w-full">
                <svg viewBox="0 0 21 21" class="size-5" aria-hidden="true"><path fill="#f25022" d="M0 0h10v10H0z"/><path fill="#7fba00" d="M11 0h10v10H11z"/><path fill="#00a4ef" d="M0 11h10v10H0z"/><path fill="#ffb900" d="M11 11h10v10H11z"/></svg>
                {{ __('ui.auth.microsoft') }}
            </a>
            <p class="mt-3 text-sm text-muted">{{ __('ui.auth.microsoft_hint') }}</p>
        @endif
        @if (config('portal.local_auth'))
            <a :href="@js(route('login')) + '?return=' + encodeURIComponent(here)" class="btn mt-4 w-full">{{ __('ui.auth.with_password') }}</a>
        @endif
        @unless (filled(config('services.microsoft.client_id')) || config('portal.local_auth'))
            <p class="mt-6 rounded-2xl bg-soft p-4 font-semibold text-warn">{{ __('ui.auth.no_method') }}</p>
        @endunless
    </div>
</div>
