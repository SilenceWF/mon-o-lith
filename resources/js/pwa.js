// Installable Hub + notifications on this device. Everything here is optional and quietly does nothing where the browser
// cannot do it (plain http, old browsers, iPhone outside the Home Screen).
import { send, toast } from './http';

const meta = () => {
    const el = document.querySelector('meta[name="hub-push"]');
    try {
        return el ? JSON.parse(el.content) : null;
    } catch (e) {
        return null;
    }
};

const standalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
const ios = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

// base64url → bytes, as pushManager.subscribe wants the server key.
const key = (b64) => {
    const raw = atob((b64 + '='.repeat((4 - (b64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, (c) => c.charCodeAt(0));
};

let installEvent = null;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    installEvent = e;
    window.dispatchEvent(new CustomEvent('pwa-state'));
});
window.addEventListener('appinstalled', () => {
    installEvent = null;
    window.dispatchEvent(new CustomEvent('pwa-state'));
});

let registration = null;
export async function registerWorker() {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return null;
    try {
        registration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
    } catch (e) {
        registration = null;
    }
    return registration;
}

export function deviceComponent() {
    return {
        installable: false,
        installed: standalone(),
        iosHint: false,
        push: false, // can this browser + this Hub do push at all
        on: false,
        blocked: false,
        needsHome: false,
        busy: false,
        async init() {
            const config = meta();
            const reg = await registerWorker();
            const supported = !!reg && 'PushManager' in window && 'Notification' in window;
            this.push = !!config && supported;
            this.needsHome = !!config && ios() && !standalone() && !supported;
            this.refresh();
            window.addEventListener('pwa-state', () => this.refresh());
            if (this.push) {
                const sub = await reg.pushManager.getSubscription();
                this.on = !!sub && Notification.permission === 'granted';
                // Tell the server once a day that this device is still in use (devices that never check in are deleted after 90 days).
                if (this.on && Date.now() - Number(localStorage.getItem('hub.push.seen') || 0) > 86400000) {
                    send('/push/subscribe', 'POST', sub.toJSON()).then(() => localStorage.setItem('hub.push.seen', String(Date.now()))).catch(() => {});
                }
                this.blocked = Notification.permission === 'denied';
            }
        },
        refresh() {
            this.installed = standalone();
            this.installable = !!installEvent && !this.installed;
            this.iosHint = ios() && !this.installed && !installEvent;
        },
        async install() {
            if (!installEvent) return;
            installEvent.prompt();
            await installEvent.userChoice.catch(() => null);
            installEvent = null;
            this.refresh();
        },
        async toggle() {
            if (this.busy || !this.push) return;
            this.busy = true;
            const labels = window.__i18n || {};
            try {
                const reg = await navigator.serviceWorker.ready;
                const existing = await reg.pushManager.getSubscription();
                if (existing) {
                    await send('/push/unsubscribe', 'POST', { endpoint: existing.endpoint });
                    await existing.unsubscribe();
                    this.on = false;
                    toast(labels.pushOff || '');
                } else {
                    const permission = await Notification.requestPermission();
                    this.blocked = permission === 'denied';
                    if (permission !== 'granted') return;
                    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(meta().key) });
                    await send('/push/subscribe', 'POST', sub.toJSON());
                    this.on = true;
                    toast(labels.pushOn || '');
                }
            } catch (e) {
                toast(e.message || labels.pushFailed || '');
            } finally {
                this.busy = false;
            }
        },
        async test() {
            try {
                await send('/push/test', 'POST');
                toast((window.__i18n || {}).pushTest || '');
            } catch (e) {
                toast(e.message);
            }
        },
    };
}

// Signed-out pages register the worker too, so the offline page and the install prompt work on the sign-in screen.
registerWorker();
