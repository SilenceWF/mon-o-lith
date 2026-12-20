// Livewire bundles Alpine. Importing both from Livewire's ES build lets Vite ship one local file
// (nothing is loaded from a CDN) and lets us register Alpine components before it starts.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { send, toast } from './http';
import './appearance.js';
import './glass.js';
import { rememberTheme } from './theme.js';
import { deviceComponent } from './pwa.js';
import signage from './signage.js';

// Pushed updates are optional (HUB_LIVE=reverb); the code is only fetched when the server asks for it.
const live = document.querySelector('meta[name="hub-live"]');
if (live) {
    import('./live.js').then((m) => m.startLive(JSON.parse(live.content)));
}

Alpine.data('device', deviceComponent);
Alpine.data('signage', signage);

Alpine.data('toast', () => ({
    open: false,
    text: '',
    timer: null,
    show(text) {
        this.text = text;
        this.open = true;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => (this.open = false), 2600);
    },
}));

// Theme: system → light → dark. Saved in this browser and, when signed in, on the account.
Alpine.data('themeToggle', (url, signedIn) => ({
    pref: document.documentElement.dataset.themePref || 'system',
    labels: {},
    init() {
        this.labels = JSON.parse(this.$el.dataset.labels || '{}');
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => this.apply());
    },
    apply() {
        const dark = this.pref === 'dark' || (this.pref === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        document.documentElement.dataset.themePref = this.pref;
        rememberTheme();
        window.dispatchEvent(new CustomEvent('themechange'));
    },
    cycle() {
        const order = ['system', 'light', 'dark'];
        this.pref = order[(order.indexOf(this.pref) + 1) % order.length];
        try {
            localStorage.setItem('theme', this.pref);
        } catch (e) {
            /* private mode */
        }
        this.apply();
        if (signedIn) send(url, 'POST', { theme: this.pref }).catch(() => {});
    },
}));

// The rail: kept open or collapsed, remembered in this browser (html[data-dock] is read by the CSS and restored by theme.js).
Alpine.data('dock', () => ({
    pinned: document.documentElement.dataset.dock === 'open',
    toggle() {
        this.pinned = !this.pinned;
        document.documentElement.dataset.dock = this.pinned ? 'open' : 'closed';
        rememberTheme();
        try {
            localStorage.setItem('dockPinned', this.pinned ? '1' : '0');
        } catch (e) {
            /* private mode */
        }
    },
}));

// ⌘K palette: type to filter, arrows and Enter to go. Matching ignores capitals and Greek accents.
// For signed-in people a typed sentence can also be a quick action ("todo call Maria tomorrow"): the server says what a line
// would do (/palette/actions) and does it when it is chosen (/palette/run). Ordinary searching never leaves the browser:
// only lines that start with a known verb (or are a setting word such as "dark") are sent.
const plain = (text) => String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/ς/g, 'σ');
Alpine.data('palette', (entries, quick = null) => ({
    open: false,
    q: '',
    active: 0,
    items: entries,
    remote: [],
    found: [],
    busy: false,
    seq: 0,
    timer: null,
    seekSeq: 0,
    seekTimer: null,
    init() {
        this.$watch('q', () => {
            this.ask();
            this.seek();
        });
    },
    get results() {
        const q = plain(this.q).trim();
        const local = q ? this.items.filter((i) => plain(i.label).includes(q) || plain(i.hint).includes(q)) : this.items;
        const seen = new Set(local.map((i) => i.url));
        return [...this.remote, ...local, ...this.found.filter((f) => !seen.has(f.url))];
    },
    // People, rooms, equipment, boards, visitors and my own to-dos matching what is typed (signed in only).
    seek() {
        clearTimeout(this.seekTimer);
        const line = this.q.trim();
        const n = ++this.seekSeq;
        if (!quick || line.length < 2) {
            this.found = [];
            return;
        }
        this.seekTimer = setTimeout(async () => {
            try {
                const res = await fetch(`/palette/search?q=${encodeURIComponent(line)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (n !== this.seekSeq || !res.ok) return;
                this.found = (await res.json()).results;
            } catch (e) {
                /* offline: pages and apps still work */
            }
        }, 180);
    },
    // Is this line worth asking the server about?
    wanted(line) {
        if (!quick) return false;
        const folded = plain(line).replace(/\s+/g, ' ');
        const first = folded.split(' ')[0];
        return quick.exact.includes(folded) || (folded.includes(' ') && quick.words.includes(first));
    },
    ask() {
        clearTimeout(this.timer);
        const line = this.q.trim();
        const n = ++this.seq;
        if (!this.wanted(line)) {
            this.remote = [];
            return;
        }
        this.timer = setTimeout(async () => {
            try {
                const res = await fetch(`/palette/actions?q=${encodeURIComponent(line)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (n !== this.seq || !res.ok) return;
                this.remote = (await res.json()).actions.map((a) => ({ ...a, action: true, url: `action:${a.id}` }));
                this.active = 0;
            } catch (e) {
                /* offline or signed out: the plain search still works */
            }
        }, 140);
    },
    show() {
        this.open = true;
        this.q = '';
        this.remote = [];
        this.found = [];
        this.active = 0;
        this.$nextTick(() => this.$refs.q.focus());
    },
    move(step) {
        const n = this.results.length;
        if (n) this.active = (this.active + step + n) % n;
    },
    go(item) {
        item = item || this.results[this.active];
        if (!item) return;
        if (item.action) return this.act(item);
        this.open = false;
        item.internal ? Livewire.navigate(item.url) : window.open(item.url, '_blank', 'noopener');
    },
    async act(item) {
        if (this.busy) return;
        if (!item.run) return toast(item.hint);
        this.busy = true;
        try {
            const done = await send('/palette/run', 'POST', { q: this.q.trim(), id: item.id });
            this.open = false;
            if (done.message) toast(done.message);
            if (done.reload) window.location.reload();
            else if (done.url) Livewire.navigate(done.url);
        } catch (e) {
            toast(e.message || (window.__i18n || {}).quickFailed || '');
        } finally {
            this.busy = false;
        }
    },
}));

// A soft light that follows the pointer across glass tiles: <div x-glint>.
Alpine.directive('glint', (el) => {
    el.setAttribute('data-glint', '');
    el.addEventListener('pointermove', (e) => {
        const r = el.getBoundingClientRect();
        el.style.setProperty('--mx', `${e.clientX - r.left}px`);
        el.style.setProperty('--my', `${e.clientY - r.top}px`);
    });
});

// When a session ends while a page is open, ask for sign-in in place instead of showing Livewire's error dialog.
Livewire.interceptRequest(({ onError }) => {
    onError(({ response, preventDefault }) => {
        if (response && (response.status === 419 || response.status === 401)) {
            preventDefault();
            window.dispatchEvent(new CustomEvent('hub:signin'));
        }
    });
});

import './rooms.js';
import { registerBoard } from './board/index.js';
import { initSakuga } from './sakuga.js';

registerBoard(Alpine);
initSakuga();

Livewire.start();
