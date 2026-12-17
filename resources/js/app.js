// Livewire bundles Alpine. Importing both from Livewire's ES build lets Vite ship one local file
// (nothing is loaded from a CDN) and lets us register Alpine components before it starts.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { send } from './http';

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

// A soft light that follows the pointer across glass tiles: <div x-glint>.
Alpine.directive('glint', (el) => {
    el.setAttribute('data-glint', '');
    el.addEventListener('pointermove', (e) => {
        const r = el.getBoundingClientRect();
        el.style.setProperty('--mx', `${e.clientX - r.left}px`);
        el.style.setProperty('--my', `${e.clientY - r.top}px`);
    });
});

// When a session ends while a page is open, ask for sign-in in place instead of showing a broken page.
Livewire.hook('request', ({ fail }) => {
    fail(({ status, preventDefault }) => {
        if (status === 419 || status === 401) {
            preventDefault();
            window.dispatchEvent(new CustomEvent('hub:signin'));
        }
    });
});

window.Alpine = Alpine;
Livewire.start();
