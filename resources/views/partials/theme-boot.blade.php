{{-- Runs before the first paint so the page never flashes the wrong theme. --}}
<script>
(function () {
    var d = document.documentElement, pref = @json(auth()->user()?->theme);
    try { pref = pref || localStorage.getItem('theme'); } catch (e) {}
    pref = ['light', 'dark', 'system'].indexOf(pref) >= 0 ? pref : 'system';
    var dark = pref === 'dark' || (pref === 'system' && window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
    d.dataset.theme = dark ? 'dark' : 'light';
    d.dataset.themePref = pref;
    try { d.dataset.dock = localStorage.getItem('dockPinned') === '1' ? 'open' : 'closed'; } catch (e) { d.dataset.dock = 'closed'; }
    d.dataset.font = @json(setting('branding.font', 'commissioner'));
    d.dataset.style = @json(app(\App\Support\Styles::class)->resolve(auth()->user()));
})();
</script>
