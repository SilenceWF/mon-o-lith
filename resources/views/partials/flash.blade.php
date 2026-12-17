@if (session('status'))
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-ok/30 bg-ok/10 px-5 py-4 font-semibold text-ok" role="status">
        {!! icon_svg('circle-check', 'size-6 shrink-0') !!}<span>{{ session('status') }}</span>
    </div>
@endif
@if ($errors->any())
    <div class="mb-6 rounded-2xl border border-bad/30 bg-bad/10 px-5 py-4 font-semibold text-bad" role="alert">
        <ul class="space-y-1">
            @foreach ($errors->all() as $error)
                <li class="flex items-start gap-3">{!! icon_svg('triangle-alert', 'size-6 shrink-0') !!}<span>{{ $error }}</span></li>
            @endforeach
        </ul>
    </div>
@endif
