{{-- The logo alone when one is set (it normally contains the name); otherwise the company name.
     A pack may give a second logo for the dark theme (branding.logo_dark). --}}
@php($logoUrl = app(\App\Support\Logo::class)->url())
@php($logoDarkUrl = app(\App\Support\LogoDark::class)->url())
@php($companyName = setting('company.name', config('app.product')))
<span class="flex items-center gap-3">
    @if ($logoUrl)
        <img src="{{ $logoUrl }}" alt="{{ $companyName }}" @class([$size ?? 'h-11', 'w-auto max-w-48 object-contain', 'logo-light' => $logoDarkUrl])>
        @if ($logoDarkUrl)
            <img src="{{ $logoDarkUrl }}" alt="{{ $companyName }}" class="logo-dark {{ $size ?? 'h-11' }} w-auto max-w-48 object-contain">
        @endif
    @else
        <span class="text-xl font-extrabold tracking-tight">{{ $companyName }}</span>
    @endif
</span>
