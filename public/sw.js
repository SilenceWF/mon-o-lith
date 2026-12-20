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
            // Buttons (Snooze, Done): the browser shows what it can; each press posts to the signed link that came with the message.
            actions: (data.actions || []).map((a) => ({ action: a.action, title: a.title })),
            data: { url: data.url || '/', act: Object.fromEntries((data.actions || []).map((a) => [a.action, a.url])) },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const button = event.action && event.notification.data?.act?.[event.action];
    if (button) {
        // Only a link on this Hub is ever called, and the answer is shown for a moment so you know it worked.
        const link = new URL(button, self.location.origin);
        if (link.origin !== self.location.origin) return;
        event.waitUntil(
            fetch(link.href, { method: 'POST', headers: { Accept: 'application/json' }, credentials: 'omit' })
                .then((res) => res.json().then((json) => json.message || ''))
                .catch(() => '')
                .then((message) => (message ? self.registration.showNotification(message, { tag: 'hub-action', silent: true, icon: '/pwa/icon-192.png', badge: '/pwa/badge-96.png' }) : null))
                .then(() => new Promise((done) => setTimeout(done, 3500)))
                .then(() => self.registration.getNotifications({ tag: 'hub-action' }))
                .then((list) => list.forEach((n) => n.close())),
        );
        return;
    }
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
