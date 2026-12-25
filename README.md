# mon-o-lith

**The company hub: one front door for every internal app, the employee directory with roles and
permissions, and meeting-room booking.** One page that never reloads, a glass-style interface with
backgrounds people choose themselves, Microsoft Entra ID sign-in only when it is needed, and an
append-only audit trail that serves as ISO/IEC 27001 evidence. Each company runs it with its own logo,
colours, backgrounds, departments, roles, app tiles, rooms and people through a **company pack**.

[Ελληνικά](README.el.md)

**Start here:** [Your company on the Hub in 30 minutes](docs/QUICKSTART.md) · [Company pack guide](docs/PACK_GUIDE.md) ·
[Privacy (GDPR)](docs/PRIVACY.md) · [Security](SECURITY.md) · [Translating](docs/TRANSLATING.md) · [Contributing](CONTRIBUTING.md) ·
[Changelog](CHANGELOG.md)

Open source under the Apache-2.0 licence, in English and Greek, for a company of 20 or 2,000 that wants one front door for its internal
apps and wants to run it itself: your server, your data, no subscription. It is young: complete enough to run a company on, and
still changing, so please read the [changelog](CHANGELOG.md) before you update.

## Try it in a minute

You need [Docker](https://docs.docker.com/get-docker/). One command starts the Hub with a fictional company (Helios Foods), with bookings, a visitor, a banner and a new starter already in it:

```bash
docker run --rm -p 127.0.0.1:8000:8000 ghcr.io/silencewf/mon-o-lith-demo
```

Open http://localhost:8000 and sign in as `admin@helios-foods.example` with the password `password` (also `manager@`, `employee@`, `auditor@`, `reception@` at the same address). It starts in English; `-e DEMO_LOCALE=el` opens it in Greek, and nothing is kept when you stop it.
Everything in it is fictional and the password is known to everybody, so keep it on your own computer, as the command does. No Docker? [docs/INSTALL.md](docs/INSTALL.md) has the same in four lines of PHP.

**For anybody on the internet to try:** switch on the public demo, where every visitor gets a copy of the fictional company of their own: [docs/PUBLIC_DEMO.md](docs/PUBLIC_DEMO.md).

**For a real server:** download the **release zip** from the [releases page](https://github.com/SilenceWF/mon-o-lith/releases) (PHP 8.3 and a web server, no Composer or Node) or use the Docker image; both are explained in [docs/INSTALL.md](docs/INSTALL.md).

## Features

- **One page, no refreshes:** pages change in place (the background, top bar and dock stay), and what other people change shows up by itself: a booking made by a colleague appears on your calendar within seconds.
- **Open front door, sign in on demand:** visitors see the tiles the company marks public and which rooms are free or busy (never titles or names). Anything else opens a "Sign in with Microsoft" sheet and brings you back to where you were. A session that ends mid-use asks to sign in again in place.
- **App launcher:** tiles for your other apps (training, projects, inspections, helpdesk, …), "coming soon" tiles, a ⌘K / Ctrl+K search that ignores capitals and Greek accents. Each tile is public, for any signed-in person, or for people holding a permission.
- **Roles and permissions that you control:** four built-in roles (administrator, manager, auditor, employee) plus your own, each a set of permissions chosen in a matrix. A role can be held company-wide or for **one department** ("approve rooms for Logistics"). Roles and departments are managed in the Hub; people and departments come from Microsoft 365.
- **Meeting rooms:** no-show release (a QR sticker on the door to check in, or the room is given back) and walk-in booking by scanning a free room; day, week and month calendar with a column per room, click or drag to book, drag a booking to move or resize it, recurring bookings (daily to yearly, edit this / this and following / all), conflict-free by construction, internal/external types, optional approval per room, "find a room" by time, capacity and equipment, my bookings, approvals, `.ics` and Excel export, confirmations by email, a wall display for a tablet at the door.
- **Announcements:** a banner under the header for what people must notice (closures, maintenance, drills): everybody or some departments, dates, closable or not, optionally also by the bell and phones. [docs/ANNOUNCEMENTS.md](docs/ANNOUNCEMENTS.md)
- **Planner:** personal to-dos and reminders (once, daily, weekdays, weekly, monthly) that arrive in a notification bell in the top bar and, if wanted, by email. Private to each person. [docs/PLANNER.md](docs/PLANNER.md)
- **Equipment and vehicles:** who has the laptop or the company car and what is free right now, with a take-and-return log (not a booking), the fuel level for cars, overdue reminders, insurance / KTEO / service deadlines with reminders in good time, QR stickers and a history. [docs/EQUIPMENT.md](docs/EQUIPMENT.md)
- **Boards:** an infinite canvas with a dot grid, in the spirit of Miro: sticky notes, text, shapes, arrows that stay connected, drawing, frames and pictures; drag, resize, align, undo, copy between boards, export as a picture or data. A board is personal (shared with chosen people), a department's, or the whole company's (like an announcement, with pinning and an "updated" marker). Several people can work on one at once and see each other, comment on it with pins, vote with dots and point with a laser. Starting points: Kanban, retrospective, brainstorm, SWOT, meeting notes, week plan, announcement. [docs/BOARDS.md](docs/BOARDS.md)
- **New-starter checklists:** per department (and for everybody), who does what by when: the new colleague, their manager, or whoever holds a role such as HR or IT. A laptop step is done by itself once the person holds one, the welcome-meeting step books the room with one button, links can lead to the induction course in your training system, and each person is told once what is theirs. [docs/ONBOARDING.md](docs/ONBOARDING.md)
- **Connected apps:** the company's other apps (training first) can say "something waits for you" in the Hub: a notice under the header, in My day, the bell and the daily summary, with only a title, a date and a link stored. Signed calls, set up in Settings. [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md)
- **Where I work (voluntary):** each person can say, for today and two weeks ahead, whether they are in the office, remote or away: shown on the Colleagues page and as a count on the home page. Never detected, never required, saying nothing is not "absent", no history. [docs/PRESENCE.md](docs/PRESENCE.md)
- **Notifications you control:** for each kind of notice (reminders, booking decisions, arrived visitors, overdue equipment, comments, announcements) every person chooses the bell, their phone and email, can pause the phone or set quiet hours, and the company sets where people start. [docs/NOTIFICATIONS.md](docs/NOTIFICATIONS.md)
- **Installs on phones, no app store:** the Hub can be added to the home screen of Android, iPhone and desktop like an app (own icon, full screen, a "no connection" page), and reminders can arrive as notifications even when it is closed. Nothing to build for Android or iOS. [docs/PWA.md](docs/PWA.md)
- **My day:** meetings, visitors you expect, reminders, to-dos, equipment due back and what waits for your decision, in one list. [docs/MY_DAY.md](docs/MY_DAY.md)
- **Search everything from one box:** colleagues, rooms, equipment, boards, visitors and your own to-dos from ⌘K / Ctrl+K, accents and capitals ignored. [docs/QUICK_ACTIONS.md](docs/QUICK_ACTIONS.md)
- **Type a sentence in the search box:** `todo call Maria tomorrow`, `remind me … in 2h`, `room tomorrow 14:00`, `new board Q1 planning`, `take laptop`, `dark` — English or Greek, ⌘K / Ctrl+K. [docs/QUICK_ACTIONS.md](docs/QUICK_ACTIONS.md)
- **Wall displays:** a TV or tablet that turns by itself through rooms free now, today in the rooms, company announcements and free equipment, with no sign-in and a revocable link. [docs/SIGNAGE.md](docs/SIGNAGE.md)
- **Visitors:** employees announce who they expect and can email them an invitation with a QR code, the front desk scans it (or types a short code) and checks people in and out with one tap, the host is notified on arrival, multi-day passes for contractors, printable badges with a QR code, an optional site-safety briefing the visitor confirms on the ticket, and records delete themselves after 90 days. [docs/VISITORS.md](docs/VISITORS.md)
- **Five styles:** Liquid Glass (the default), Modern clean, Minimal, Cartoon and Pastel, each in light and dark, chosen per person in Appearance (the company sets the default in the pack: `branding.style`). Your accent colour and logo stay in every style. Pastel greets you with an illustrated landscape and Cartoon with an anime city skyline (morning, afternoon, evening or night, in light and dark) that follows the real sunrise and sunset where your company is; anyone can pick a scene instead and the Hub remembers it. [docs/STYLES.md](docs/STYLES.md)
- **Glass design:** translucent panels over a background of your choice: built-in gradients, the company's own (colours or pictures), a plain colour, or a personal upload, with dimming and drift. Light and dark theme, Greek and English. Phones get a tab bar.
- **Administration:** people (search, roles, departments, Excel import/export), departments, roles matrix, app tiles, Microsoft 365 approval queue with default mappings, settings (company, logos, e-mail, system check, pack upload), audit trail with an integrity check.
- **Microsoft 365:** sign-in, mail through Graph, and a nightly directory sync (new people wait for approval; leavers are deactivated, with a safety brake; administrators are never touched).
- **Privacy (GDPR):** retention periods you can change, leavers anonymised automatically, everyone can download their own data, a plain privacy notice, an audit trail without names or emails. [docs/PRIVACY.md](docs/PRIVACY.md)
- **Audit evidence:** filter the trail by period, person and area; hand an auditor an evidence file they can verify without the Hub (`php artisan audit:verify-file`), a printable report, or an access review of who can do what. [docs/AUDIT.md](docs/AUDIT.md)
- **Security:** server-side permission checks on every action, append-only hash-chained audit log (database triggers), encrypted sessions, no external CDNs. See [docs/SECURITY_NOTES.md](docs/SECURITY_NOTES.md).

**Not yet:** a redesign of GLPI. (Meeting rooms start clean: old MRBS bookings are not imported.)

## A look

| | |
| --- | --- |
| ![Home: launcher, rooms now, my bookings](docs/screenshots/home.jpg) | ![Day calendar with a column per room](docs/screenshots/rooms-day.jpg) |
| **Home:** the apps you may open, which rooms are free now, your bookings today. | **Meeting rooms:** a column per room, click or drag to book. |
| ![Choose the background behind the glass](docs/screenshots/appearance.jpg) | ![Dark theme](docs/screenshots/rooms-dark.jpg) |
| **Appearance:** built-in, company and personal backgrounds. | **Dark theme**, light or follow the device. |
| ![Booking sheet](docs/screenshots/booking-sheet.jpg) | ![Phone](docs/screenshots/phone-rooms.jpg) |
| **Booking sheet** with repeat, type and approval. | **On a phone:** tab bar, one room at a time. |
| ![My day](docs/screenshots/my-day.jpg) | ![Front desk](docs/screenshots/visitors-desk.jpg) |
| **My day:** meetings, visitors, reminders and to-dos in one list. | **Front desk:** who is expected, who is on site, one tap to check in. |
| ![A visitor's ticket on a phone](docs/screenshots/visitor-ticket.jpg) | ![Privacy and data](docs/screenshots/privacy.jpg) |
| **Visitor's ticket:** a QR code and a short code, no account needed. | **Privacy and data:** retention periods, what is kept and why, requests. |
| ![Health](docs/screenshots/health.jpg) | |
| **Health:** is the scheduler running, did each job finish. | |

Visitors (not signed in) see the open front door: [docs/screenshots/guest-home.jpg](docs/screenshots/guest-home.jpg). Screenshots show the fictional demo company.

## Quick start from source (local, about 2 minutes)

Without Composer and Node, use the release zip ([docs/INSTALL.md](docs/INSTALL.md)). From source you need PHP 8.3+ with `intl`, `zip`, `xml`, `gd`, `mbstring`, `fileinfo`, `pdo_sqlite` (or `pdo_mysql`); Composer; Node 20+. **Admin → Settings → System check** lists anything missing.

```bash
git clone https://github.com/SilenceWF/mon-o-lith.git && cd mon-o-lith
```

```bash
composer install && npm install && npm run build
```

```bash
cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate
```

```bash
php artisan pack:install packs/demo
```

```bash
php artisan serve
```

Open http://localhost:8000. Visitors see the open front door; sign in with a demo account (password `password`):

| Role | Email |
| --- | --- |
| Administrator | `admin@helios-foods.example` |
| Manager (Quality) | `manager@helios-foods.example` |
| Employee | `employee@helios-foods.example` |
| Auditor (read-only) | `auditor@helios-foods.example` |

The demo company and every person in it are fictional.

## Run with Docker (app + scheduler + MySQL + Nginx)

```bash
cp .env.example .env
```

Edit `.env`: set `APP_URL`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, and set `APP_KEY` to the output of `docker run --rm php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32));"`. Then:

```bash
docker compose up -d --build
```

```bash
docker compose exec app php artisan pack:install packs/demo
```

The app is on port `8080` (change `HTTP_PORT`). Put your own pack in `packs/` (mounted read-only) or upload it as a `.zip` on the first-run screen.

## Hosting on Windows (Laragon) with HTTPS

Step by step, including an internal-CA certificate, the Apache vhost, firewall and scheduler: [docs/HOSTING_WINDOWS.md](docs/HOSTING_WINDOWS.md).

## Set it up for your company

1. Create your pack: `php artisan pack:new <your-company> --name="Your Company" --locales=en --admin-name="Your Name" --admin-email=you@your-company.com`. It copies the commented skeleton to `packs/<your-company>` and checks it. [docs/PACK_GUIDE.md](docs/PACK_GUIDE.md) explains every file.
2. Edit the files, then check them: `php artisan pack:install packs/<your-company> --validate-only`.
3. Install it: `php artisan pack:install packs/<your-company>` (or upload the zipped folder on the first-run screen).
4. Adjust people, departments, roles and tiles in **Admin**.

The whole path, with hosting, the scheduler, email and privacy, is in [docs/QUICKSTART.md](docs/QUICKSTART.md).

Keep your pack in a **private** place: `packs/*` is git-ignored here, apart from the skeleton and the demo.

## Roles and permissions

| Built-in role | Can |
| --- | --- |
| Employee | Open the apps they may see, see rooms, book rooms. |
| Manager | Also book for others and see the people directory. Typically held for one department (e.g. approving that department's rooms). |
| Auditor | Read every room booking, the people directory and the audit trail, and export. Change nothing. |
| Administrator | Everything: people, roles, tiles, settings, rooms. |

Roles, permissions and departments belong to the Hub and are stored in its own database: they **work without Microsoft 365**, and the directory sync never changes them. Microsoft 365 only provides identities (and, if you switch it on, a queue of new people with *suggested* roles and departments that an administrator confirms). People can also be added by hand, by Excel/CSV import or by the pack.

Add your own roles in the pack (`roles.yaml`) or in **Admin → Roles**; the permission list is in [docs/PACK_GUIDE.md](docs/PACK_GUIDE.md). New modules bring their own permissions ([docs/MODULE_GUIDE.md](docs/MODULE_GUIDE.md)).

## Microsoft Entra ID sign-in

1. In the Entra admin centre: **App registrations → New registration**.
2. Redirect URI (*Web*): `https://<your-host>/auth/microsoft/callback`.
3. **Certificates & secrets** → new client secret.
4. Put the values in `.env`:

```dotenv
MICROSOFT_CLIENT_ID=<Application (client) ID>
MICROSOFT_CLIENT_SECRET=<secret value>
MICROSOFT_TENANT_ID=<Directory (tenant) ID>
```

People sign in only if they are on the roster. The Microsoft account ID is their identity; an email address only links their *first* sign-in, and only when `MICROSOFT_TENANT_ID` is your own tenant's ID (with `common`, nobody is linked by address). Once SSO works, set `ENABLE_LOCAL_AUTH=false`.

The other company apps use the same tenant, so moving from the Hub to one of them normally does not ask for a password again (Microsoft's session signs you in silently).

## Email through Microsoft 365 (Graph)

1. IT lets the app send from **one** mailbox only, with Exchange Online *RBAC for Applications* (a shared mailbox such as `rooms@company.com` is best):

    ```powershell
    New-ServicePrincipal -AppId <Client ID> -ObjectId <Enterprise Application object ID> -DisplayName "mon-o-lith"
    New-ManagementScope -Name "mon-o-lith mailbox" -RecipientRestrictionFilter "PrimarySmtpAddress -eq 'rooms@company.com'"
    New-ManagementRoleAssignment -App <Client ID> -Role "Application Mail.Send" -CustomResourceScope "mon-o-lith mailbox"
    ```

    Do **not** grant `Mail.Send` as an application permission in Entra: that allows sending as anyone.
2. In `.env`: `MAIL_MAILER=graph`, `MAIL_FROM_ADDRESS=rooms@company.com`, the real `MICROSOFT_TENANT_ID`; then `php artisan config:clear`.
3. **Admin → Settings → Email**: send a test email, then turn sending on.

## Microsoft 365 directory sync

Needs the Graph **application** permission `User.Read.All` (admin consent) on the same Entra app and the real `MICROSOFT_TENANT_ID`. In **Admin → Microsoft 365** run a test, then switch it on. It runs nightly at 02:15 through the scheduler. New accounts wait in the approval queue, where you pick roles and departments (pre-selected from the Microsoft 365 department and your mappings). Mapping by **security group** is optional and needs the extra Graph permission `GroupMember.Read.All`.

## Scheduler (directory sync, recurring bookings, reminders)

The nightly sync, the extension of recurring bookings, delivery of reminders and the overdue reminders for equipment need Laravel's scheduler running every minute:

- Linux: cron `* * * * * cd /path/to/app && php artisan schedule:run`. Docker: the `scheduler` service does it.
- Windows (e.g. Laragon): Task Scheduler → run every 1 minute → program `C:\laragon\bin\php\<version>\php.exe`, arguments `artisan schedule:run`, start in the application folder.

## Live updates

By default open pages ask the server again every few seconds while the tab is visible (`HUB_POLL_SECONDS`, default 20), which needs no extra process and works the same on Windows, Linux and Docker. Increase the interval to lighten the server.

For changes that show up at once, run Laravel Reverb (`HUB_LIVE=reverb`; Docker: `docker compose --profile live up -d`). Only "something changed in room N" is pushed, never titles or names. Setup for Docker, Linux and Windows: [docs/LIVE_UPDATES.md](docs/LIVE_UPDATES.md).

## Where is my data? Backups

| What | Where |
| --- | --- |
| All records (people, roles, rooms, bookings, audit log, settings) | The database in `.env` (SQLite: `database/database.sqlite` by default). |
| Personal background pictures | `storage/app/private/backgrounds/` |
| Logos, favicon, pack backgrounds | `storage/app/pack/` |
| Application log | `storage/logs/laravel.log` |

Back up the database **and** `storage/app/` together. `audit_logs` cannot be changed or deleted (database triggers), and `php artisan audit:verify` detects tampering.

## Is it running properly?

**Administration → Health** shows whether the scheduler (reminders, alerts, data clean-up) runs and whether each job finished,
and a token-protected `/health` address lets IT's monitoring tool watch it. [docs/HEALTH.md](docs/HEALTH.md)

## Privacy (GDPR)

The Hub deletes what it collects by itself after short, configurable periods, anonymises people some time after they leave,
lets everybody download their own data (**/me/data**) and publishes a plain privacy notice (**/privacy**). The audit trail holds
numbers, not names or emails, and shortened IP addresses. The law gives principles, not fixed periods: the defaults are conservative
choices for your data protection officer to confirm. [docs/PRIVACY.md](docs/PRIVACY.md)

## Backups

`php artisan hub:backup` makes one encrypted zip with the database, the uploaded files and your pack (nightly if you set `BACKUP_ENABLED=true`);
**Administration → Backups** lists them; `php artisan hub:restore <file>` puts one back, also on a new server, and repeats the erasures made
since, so deleted people do not come back. Try a restore before you need one. [docs/BACKUP.md](docs/BACKUP.md)

## Updating an existing Hub

```bash
git pull
composer install
npm install && npm run build
php artisan migrate
php artisan hub:sync-roles
php artisan optimize:clear
```

Do not skip `composer install`: updates add libraries (QR codes, push notifications). A Hub that missed it still opens, and
**Administration → Settings → System check** lists what is missing. If a page ever shows "Server Error", the reason is in
`storage/logs/laravel.log`.

## Useful commands

| Command | What it does |
| --- | --- |
| `php artisan pack:new <name>` | Start a new company pack from the skeleton |
| `php artisan pack:install <folder or zip>` | Install or update a company pack (idempotent) |
| `php artisan pack:install <path> --validate-only` | Check a pack and list every problem |
| `php artisan hub:backup` / `hub:restore <file>` | Back up (database, files, pack) / restore, see [docs/BACKUP.md](docs/BACKUP.md) |
| `php artisan hub:doctor` | Check this installation (PHP, `.env`, database, folders, scheduler, mail, sign-in) and say what to fix |
| `php artisan hub:sync-roles` | Give new permissions their default grants after an update |
| `php artisan entra:sync [--dry-run]` | Sync the roster with Microsoft 365 |
| `php artisan user:password <email>` | Set a local-login password |
| `php artisan audit:verify` | Verify the audit log hash chain |
| `php artisan audit:verify-file <file>` | Check an exported evidence file on its own, see [docs/AUDIT.md](docs/AUDIT.md) |
| `php artisan test` | Run the test suite |

## Tech

Laravel 13, PHP 8.3, Livewire 4 with Alpine.js, Tailwind CSS 4 via Vite, Boxicons, Laravel Socialite, optional Laravel Reverb. Everything is bundled; nothing is loaded from a CDN.

## License

[Apache License 2.0](LICENSE). See [NOTICE](NOTICE) for third-party components.
