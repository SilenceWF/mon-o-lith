// Livewire bundles Alpine. Importing both from Livewire's ES build lets Vite ship one local file
// (nothing is loaded from a CDN) and lets us register Alpine components before it starts.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { send } from './http';
import './appearance.js';
import './glass.js';
import { rememberTheme } from './theme.js';
import { deviceComponent } from './pwa.js';

// Pushed updates are optional (HUB_LIVE=reverb); the code is only fetched when the server asks for it.
const live = document.querySelector('meta[name="hub-live"]');
if (live) {
    import('./live.js').then((m) => m.startLive(JSON.parse(live.content)));
}

Alpine.data('device', deviceComponent);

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
const plain = (text) => String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
Alpine.data('palette', (entries) => ({
    open: false,
    q: '',
    active: 0,
    items: entries,
    get results() {
        const q = plain(this.q).trim();
        return q ? this.items.filter((i) => plain(i.label).includes(q) || plain(i.hint).includes(q)) : this.items;
    },
    show() {
        this.open = true;
        this.q = '';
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
        this.open = false;
        item.internal ? Livewire.navigate(item.url) : window.open(item.url, '_blank', 'noopener');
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
