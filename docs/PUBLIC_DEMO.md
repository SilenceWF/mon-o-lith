# A public demo

Lets anybody on the internet try the Hub, without an account. Every visitor gets **a copy of the fictional company, Helios Foods, of their own**.
They can look at it as a guest, an administrator, a manager, an employee, the reception or an auditor, and change anything. Nobody else sees it, and
a copy nobody has used for two hours is deleted. There is nothing to reset at night.

> Only for a Hub that exists to be tried. While `HUB_DEMO_PUBLIC` is on, the database this Hub is configured with is never opened, so a real company's
> people would find Helios Foods instead of their own Hub.

## Switch it on

Any server that runs the Hub will do ([HOSTING_UBUNTU.md](HOSTING_UBUNTU.md), or a host for Laravel applications). It needs PHP with `pdo_sqlite`, a folder it can
write to, HTTPS, and **one** instance: the copies live on its disk. It needs no database, no email and no queue. If the disk is emptied when the host
sleeps or deploys, that is fine: the next visitor gets a new copy.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_KEY=            # php artisan key:generate --show
APP_URL=https://demo.example.com
HUB_DEMO_PUBLIC=true
DEMO_LOCALE=en      # or el
TRUSTED_PROXIES=*   # only behind a load balancer: without it every visitor seems to come from the same address
```

Build it as usual (`composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`). Do **not** run `migrate` or install a pack.
If you can, run the scheduler (`php artisan schedule:run` every minute): it prepares today's company in advance. Without it the first visitor of the day
waits about three seconds.

| Setting | Default | |
| --- | --- | --- |
| `HUB_DEMO_MINUTES` | 120 | A copy nobody has used for this long is deleted |
| `HUB_DEMO_MAX` | 200 | Copies at the same time. One takes about 1 MB |
| `HUB_DEMO_PER_HOUR` | 20 | New copies for one address, so nobody can fill the disk |
| `HUB_DEMO_DIR` | `storage/demo` | Where the copies are |

## What is switched off

Uploads (pictures, logos, people from Excel), backups, push notifications, the setup page and Microsoft 365. Emails are never sent, whatever the
environment says. Search engines are told not to list any page.

## What it keeps about visitors

One cookie with a random name for the copy, for as long as the browser is open. The address is only used, as a keyed hash, to count new copies for
one hour. Whatever a visitor types stays in their copy and goes with it.
