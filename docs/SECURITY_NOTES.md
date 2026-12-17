# Security notes

The reporting policy is in [../SECURITY.md](../SECURITY.md). This file records design decisions an operator or
a reviewer should know.

## What a visitor can reach

The Hub is open by design: anyone who can reach it on the intranet sees the home page. Without signing in:

- **Tiles**: only those the pack marks `visibility: public`; the count of the others is shown, nothing more.
- **Rooms**: whether each room is free or busy and until when. Never titles, names, descriptions or attendees.
- **Wall display** of a room: only through a signed link; titles only if that room allows it.
- Everything else (people, administration, bookings, the audit trail) redirects to sign-in. A session that ends
  while a page is open shows the sign-in sheet in place.

## Authorization

Every permission is checked on the server (`Gate::before` resolves `can('area.action')` from the person's roles,
company-wide or per department). Hiding a button is never access control. Each Livewire action authorizes
itself; identifiers in component state are locked. Inactive accounts hold no permissions. The last active
administrator cannot be removed or deactivated, and the directory sync never deactivates administrators.

## Sign-in

Microsoft Entra ID (people must be on the roster). The Microsoft account id is the identity; an e-mail address only
links a person's *first* sign-in, and only when `MICROSOFT_TENANT_ID` names your tenant (with `common` any tenant can
send any address, so nobody is linked by address). Someone linked to one Microsoft account is never taken over by
another that carries their address, and neither is the directory sync. Local email+password is for first setup and
tests (`ENABLE_LOCAL_AUTH`), audited, and rate-limited per account and address, per address and per account, so one
password tried on many accounts is stopped as well. The "return to where I was" parameter
accepts only a path on this site.

## Sessions and cookies

Database sessions, encrypted (`SESSION_ENCRYPT=true`), `HttpOnly`, `SameSite=Lax`. The cookie is `Secure` automatically when `APP_URL` starts with `https://`. Set `FORCE_HTTPS=true`
once the site is served over HTTPS (it should be, even on an intranet). Behind a reverse
proxy set `TRUSTED_PROXIES`.

## Uploads

Personal background pictures are re-encoded to WebP (metadata dropped, size limited) and stored outside the web
root; logos are checked, and SVG files with scripts, handlers or external references are refused. Files are
served by the application with `nosniff` and, for SVG, a policy that lets nothing run or load. Only signed-in people
can send files at all (including Livewire's temporary upload step), at most 20 requests a minute. The pages open to
visitors (rooms board, wall display) are throttled per address.

## Live updates

With `HUB_LIVE=reverb` a public WebSocket channel carries "something changed in room N" (no titles, no names); only
pages of your own site may connect, and every page then asks the server for what its user may see. See
[LIVE_UPDATES.md](LIVE_UPDATES.md).

## Audit trail

`audit_logs` is append-only (database triggers) and hash-chained; `php artisan audit:verify` and
**Admin → Audit trail** check the chain. Back it up with the database.

## Headers and CSP

Every page sends `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`
and, over HTTPS, `Strict-Transport-Security`. A strict `Content-Security-Policy` is **not** set yet: the interface
uses Alpine's inline expressions, which need `'unsafe-eval'`. Moving to Livewire's CSP-safe build (`csp_safe`)
means converting inline `x-data` expressions to registered components; tracked as future hardening.

## Network

The application makes no requests to CDNs, font or analytics services. Outbound traffic is limited to Microsoft
login, Microsoft Graph (directory sync and mail) when configured.
