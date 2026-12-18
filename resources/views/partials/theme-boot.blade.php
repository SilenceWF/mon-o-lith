{{-- Runs before the first paint so the page never flashes the wrong theme. --}}
<script>
(function () {
    var d = document.documentElement, pref = @json(auth()->user()?->theme);
    try { pref = pref || localStorage.getItem('theme'); } catch (e) {}
    pref = ['light', 'dark', 'system'].indexOf(pref) >= 0 ? pref : 'system';
    var dark = pref === 'dark' || (pref === 'system' && window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
    d.dataset.theme = dark ? 'dark' : 'light';
    d.dataset.themePref = pref;
    // Lens refraction of glass edges only where the browser accepts SVG filters in backdrop-filter (Chromium).
    try { if (/Chrome\//.test(navigator.userAgent) && CSS.supports('backdrop-filter', 'url(#lg-lens)')) d.dataset.glass = 'refract'; } catch (e) {}
    d.dataset.font = @json(setting('branding.font', 'commissioner'));
})();
</script>
