# Live updates

Pages that other people change while you look at them (the room calendar, "rooms now", my bookings, approvals,
find a room) stay current by themselves. Two ways, chosen with `HUB_LIVE` in `.env`:

| Mode | How | Needs |
| --- | --- | --- |
| `poll` (default) | The page asks the server again every `HUB_POLL_SECONDS` (20) while the tab is visible. | Nothing extra. Works the same on Windows, Linux and Docker. |
| `reverb` | The server pushes "something changed in room N" and open pages refresh at once (about a second). Polling stays on as a slow safety net (every 2 minutes). | The Reverb process, and a way for browsers to reach it. |

Start with `poll`. Switch to `reverb` when many people keep the calendar open all day, or when you want changes to
show up immediately.

## What is pushed

Only *that* something changed: room, kind of change (created, updated, cancelled, approved, rejected) and the
stretch of time. **No titles, no names.** On receiving it, each open page asks the server for what that person may
see, so permissions apply exactly as for a normal page load. The channel (`rooms`) is public because visitors see
the free/busy board too; only pages of your own site may connect (`REVERB_ALLOWED_ORIGINS`, by default the host of
`APP_URL`). If the push server is down, bookings still work: the failure is logged and pages fall back to polling.

## Turn it on

1. Make three values (any random strings) and put them in `.env`:

   ```dotenv
   HUB_LIVE=reverb
   BROADCAST_CONNECTION=reverb
   REVERB_APP_ID=hub
   REVERB_APP_KEY=<openssl rand -hex 16>
   REVERB_APP_SECRET=<openssl rand -hex 32>
   ```

2. Say where the app publishes to Reverb and where browsers connect (see the two cases below), then
   `php artisan config:clear`.
3. Run the Reverb server (below) and reload the page. A WebSocket to `/app/<key>` appears in the browser's
   network tab.

Back to polling at any time: `HUB_LIVE=poll`.

## Docker

The compose file has a `reverb` service in the `live` profile, and the bundled Nginx forwards `/app` and `/apps` to
it, so browsers use the same address as the page and nothing else has to be opened.

```dotenv
REVERB_PUBLISH_HOST=reverb
REVERB_PUBLISH_PORT=8080
REVERB_PUBLISH_SCHEME=http
```

```bash
docker compose --profile live up -d
```

Leave the `REVERB_CLIENT_*` values empty.

## Linux without Docker

Keep `php artisan reverb:start --host=127.0.0.1 --port=8080` running (systemd or Supervisor, restart on failure) and
forward `/app` and `/apps` from your web server, with WebSocket upgrade headers, to `127.0.0.1:8080` (see
`docker/nginx/default.conf` for an Nginx example). Publish settings: `REVERB_PUBLISH_HOST=127.0.0.1`,
`REVERB_PUBLISH_PORT=8080`, `REVERB_PUBLISH_SCHEME=http`. Leave `REVERB_CLIENT_*` empty.

## Windows (Laragon, Apache)

1. Run `php artisan reverb:start --host=127.0.0.1 --port=8080` as a service (for example with NSSM) or as a
   Scheduled Task at start-up.
2. In Apache's `httpd.conf` enable `mod_proxy`, `mod_proxy_http` and `mod_proxy_wstunnel`, and inside the HTTPS
   vhost add:

   ```apache
   ProxyPass        "/app"  "ws://127.0.0.1:8080/app"
   ProxyPassReverse "/app"  "ws://127.0.0.1:8080/app"
   ProxyPass        "/apps" "http://127.0.0.1:8080/apps"
   ```

3. `.env`: `REVERB_PUBLISH_HOST=127.0.0.1`, `REVERB_PUBLISH_PORT=8080`, `REVERB_PUBLISH_SCHEME=http`, and leave
   `REVERB_CLIENT_*` empty (browsers use the page's own `wss://` address). Without a proxy the browser would have to
   reach port 8080 itself, which a page served over HTTPS cannot do without TLS on Reverb: use the proxy.

## Check

- Open the calendar as a visitor in one window and make a booking in another: the free/busy badge changes within
  about a second.
- Stop Reverb: pages keep working and update within two minutes by themselves.

## Status of this guide

The Reverb push path was exercised end to end on Linux with a real Reverb server and a browser (a booking made from a
separate process appeared on an open page in under a second, with the poll set to two minutes). The Docker `live`
profile, the Nginx and Apache forwarding rules above and the Windows service steps follow the same settings but have
not been run on those platforms; try them on a test server first.
