# Your company on the Hub in 30 minutes

[Ελληνικά](QUICKSTART.el.md)

This is the shortest honest path from "I cloned it" to "my colleagues can sign in". Nothing here needs a developer after the
first step. Allow about 30 minutes for a first try on your own computer, and an afternoon to put it on a server.

> Replacing the room-booking tool you use today? Meeting rooms start empty: old bookings are not imported.

## 0. What you need

* A computer or server with **PHP 8.3** (extensions `intl`, `zip`, `xml`, `gd`, `mbstring`, `fileinfo`, `pdo_sqlite` or `pdo_mysql`),
  **Composer** and **Node 20+**. After installing, `php artisan hub:doctor` (or **Administration → Settings → System check**) lists anything missing.
* The names of your **departments**, the people who should be **administrators**, your **logo** (SVG or PNG) and a list of
  **rooms** if you want room booking. All of it can be changed later in the Hub.

## 1. Install the Hub (5 minutes)

No Composer or Node on your server? Use the **release zip** instead of the steps below: [INSTALL.md](INSTALL.md). Just curious? [The demo in one Docker command](INSTALL.md#1-try-it-in-a-minute-docker).

```bash
git clone https://github.com/SilenceWF/mon-o-lith.git && cd mon-o-lith
```

```bash
composer install && npm install && npm run build
```

```bash
cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate
```

Want to look around first? `php artisan pack:install packs/demo` installs a fictional company (password `password` for every
demo person), and `php artisan serve` opens it on http://localhost:8000.

## 2. Make your pack (10 minutes)

A **company pack** is a folder of small text files that makes the Hub yours. Create one:

```bash
php artisan pack:new acme --name="Acme" --locales=en --admin-name="Your Name" --admin-email=you@acme.com
```

(Languages: `el`, `en`, or both: `--locales=el,en`. Add `--timezone=Europe/London` if you are not in Athens. Run it without
options and it asks.) It creates `packs/acme/` with every file commented, and checks that the result is valid. The folder is
**ignored by git**, so your company's names and people never reach a public repository. Back it up yourself.

Now open the files, in this order of importance:

| File | What to do |
| --- | --- |
| `people.csv` | Your people: name, email, roles (`admin`, `manager`, `employee`, `auditor`), departments (`it*` = manager of IT), job title. You are the first row. |
| `departments.yaml` | Your teams. Keep the keys short and never change them later. |
| `pack.yaml` | Colours, logo, fonts, the Hub's name. Leave anything you do not care about. |
| `apps.yaml` | The tiles on the home page: links to your other apps, plus the Hub's own modules (rooms, planner, equipment, boards, visitors). Delete what you do not use. |
| `rooms.yaml` | Your meeting rooms, opening hours, who approves. |
| `assets.yaml` | Laptops, company cars… (optional). |
| `roles.yaml` | Extra roles, e.g. a "Front desk" role with `visitors.frontdesk`. |

The full list of options is in [PACK_GUIDE.md](PACK_GUIDE.md). Check as you go; this lists every problem and changes nothing:

```bash
php artisan pack:install packs/acme --validate-only
```

When it says "Pack is valid", install it (you can run this again after every edit; it updates by key and never deletes
bookings or the audit trail):

```bash
php artisan pack:install packs/acme
```

## 3. Sign in (2 minutes)

* **Local sign-in, to start:** `php artisan user:password you@acme.com`, then `php artisan serve` and sign in at
  http://localhost:8000 with your email and that password. (`ENABLE_LOCAL_AUTH=true` in `.env`, the default.)
* **Microsoft Entra ID, for everybody:** see [Microsoft Entra ID sign-in](../README.md#microsoft-entra-id-sign-in) in the README.
  Once it works, set `ENABLE_LOCAL_AUTH=false`.

## 4. Put it on a server (an afternoon)

1. **HTTPS and a web server.** Windows with Laragon: [HOSTING_WINDOWS.md](HOSTING_WINDOWS.md). Linux: point Nginx or Apache at
   `public/`. Docker: `docker compose up -d --build` (app, scheduler, MySQL and Nginx; see the README).
2. In `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-host`, a real database
   (`DB_CONNECTION=mysql` …), and `LOG_CHANNEL=daily`.
3. **The scheduler** must run every minute, or reminders, data clean-up and the nightly sync do nothing:
   `* * * * * cd /path/to/mon-o-lith && php artisan schedule:run >> /dev/null 2>&1`
   (Windows: Task Scheduler, see the README). **Administration → Health** shows whether it runs, and `/health?token=…` lets your
   monitoring watch it ([HEALTH.md](HEALTH.md)).
4. **Email** (confirmations, reminders, visitor invitations): set `MAIL_*` in `.env`, or send through Microsoft 365
   (Administration → Microsoft 365). It stays off until an administrator switches sending on.
5. **Privacy:** fill in *Data protection contact* in Administration → Settings, and have your data protection officer read
   **Administration → Privacy and data** ([PRIVACY.md](PRIVACY.md)).
6. **Back up:** set `BACKUP_ENABLED=true` and `BACKUP_PASSWORD=…` (and `BACKUP_COPY_TO` for a second copy) in `.env`, then try `php artisan hub:backup` and a `hub:restore --dry-run`. One encrypted zip holds the database, the uploads and your pack. [BACKUP.md](BACKUP.md)
7. Run `php artisan hub:doctor`: it checks PHP, extensions, `.env`, the database, folders, the scheduler, mail and sign-in, and says what to fix. It exits with an error code when something is broken, so a deployment script can use it (`--json` for monitoring, `--strict` to fail on warnings too).

## 5. Tell people

Share the address. On a phone, **Add to Home Screen** installs it like an app, and each person can switch notifications on for their device
([PWA.md](PWA.md)). Put a tablet at the front desk ([VISITORS.md](VISITORS.md)) and a TV in the lobby
([SIGNAGE.md](SIGNAGE.md)).

## Updating later

```bash
git pull
composer install
npm install && npm run build
php artisan migrate --force
php artisan hub:sync-roles
```

Your pack and your data are untouched. The README's "Updating an existing Hub" section has the details.

## Stuck?

* `php artisan hub:doctor`, and **Administration → Settings → System check**, say what is missing on the server.
* `storage/logs/laravel.log` says what went wrong.
* Search the issues, then open one: <https://github.com/SilenceWF/mon-o-lith/issues>. Please never paste real people's data.
