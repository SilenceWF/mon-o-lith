// Pushed updates (HUB_LIVE=reverb). Reverb speaks the Pusher protocol; this is the small part of it the Hub needs:
// connect, subscribe to the public "rooms" channel, answer pings, reconnect. No library, nothing from a CDN.
//
// An event only says "something changed in room N". It carries no titles or names: every component on the page marked
// data-live simply asks the server again for what this person may see.
import { Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';

export function startLive(cfg) {
    const scheme = cfg.scheme || (location.protocol === 'https:' ? 'https' : 'http');
    const host = cfg.host || location.hostname;
    const port = cfg.port ? `:${cfg.port}` : location.port && !cfg.host ? `:${location.port}` : '';
    const url = `${scheme === 'https' ? 'wss' : 'ws'}://${host}${port}/app/${encodeURIComponent(cfg.key)}?protocol=7&client=hub&version=1`;

    let socket = null;
    let retry = 0;
    let dirty = false;
    let timer = null;

    const refresh = () => {
        if (document.hidden) {
            dirty = true; // refreshed as soon as the tab is visible again
            return;
        }
        dirty = false;
        Livewire.all()
            .filter((component) => component.el?.hasAttribute('data-live'))
            .forEach((component) => component.$wire.$refresh());
    };
    const soon = () => {
        clearTimeout(timer);
        timer = setTimeout(refresh, 250); // several changes at once cause one refresh
    };

    const connect = () => {
        socket = new WebSocket(url);
        socket.onmessage = (message) => {
            let frame;
            try {
                frame = JSON.parse(message.data);
            } catch (e) {
                return;
            }
            switch (frame.event) {
                case 'pusher:connection_established':
                    retry = 0;
                    socket.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel: 'rooms' } }));
                    break;
                case 'pusher:ping':
                    socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
                    break;
                case 'pusher_internal:subscription_succeeded':
                    if (retry > 0 || dirty) soon(); // catch up on what was missed while disconnected
                    break;
                case 'booking.changed':
                    soon();
                    break;
            }
        };
        socket.onclose = () => {
            retry += 1;
            dirty = true;
            setTimeout(connect, Math.min(30000, 1000 * 2 ** Math.min(retry, 5)) + Math.random() * 500);
        };
        socket.onerror = () => socket.close();
    };

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && dirty) soon();
    });
    connect();
}
