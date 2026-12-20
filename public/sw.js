/* The Hub's service worker: what lets it be installed, show notifications that were pushed to it, and say "no connection"
   instead of the browser's dinosaur. It deliberately caches nothing else: pages are always fetched fresh, so people never see
   stale data or a stale session. */
const OFFLINE = '/offline';
const CACHE = 'hub-offline-v1';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(new Request(OFFLINE, { cache: 'reload' }))).then(() => self.skipWaiting()).catch(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') return;
    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE).then((page) => page || Response.error())));
});

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { title: event.data ? event.data.text() : '' };
    }
    const title = data.title || 'Hub';
    event.waitUntil(
        self.registration.showNotification(title, {
            body: data.body || undefined,
            tag: data.tag || undefined,
            icon: '/pwa/icon-192.png',
            badge: '/pwa/badge-96.png',
            data: { url: data.url || '/' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/', self.location.origin).href;
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            for (const client of windows) {
                if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                    return client.focus().then((c) => ('navigate' in c ? c.navigate(target) : c));
                }
            }

            return self.clients.openWindow(target);
        }),
    );
});
