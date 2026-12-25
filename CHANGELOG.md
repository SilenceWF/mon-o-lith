# Changelog

All notable changes. The Hub follows [Semantic Versioning](https://semver.org). To update, `git pull` (or check out a tag), `composer install`,
`php artisan migrate` and `php artisan hub:sync-roles` (see "Updating an existing Hub" in the README). Before 1.0, a minor version
(0.2, 0.3 …) may change things; read this file first.

## Unreleased

### Added
- **A public demo** ([docs/PUBLIC_DEMO.md](docs/PUBLIC_DEMO.md)): with `HUB_DEMO_PUBLIC=true` the Hub can be put on the internet for anybody to try. Every visitor gets a copy of the fictional company,
  can look at it as a guest, an administrator, a manager, an employee, the reception or an auditor, and can break what they like: nobody else sees it, and it is deleted when it is not used.

### Fixed
- **Top bar:** on windows between about 1000 and 1150 pixels the Hub's name, the search box and the person's name broke onto two lines. They stay on one now, at every width.
- **App tiles:** a "Coming soon" tile can now be changed into a link, and back. Its type buttons were locked, without looking locked.

## 0.1.12 (2026-12-22)

### Changed
- The Connected apps card names the Hub's own address as such, and shows each app's address once it has sent a notice.

### Added
- **Hosting on Ubuntu** ([docs/HOSTING_UBUNTU.md](docs/HOSTING_UBUNTU.md)): nginx and PHP-FPM, including how to move a Windows (Laragon) install there as it is, with its company pack and data.
- **Connected apps** say why they refused a call (wrong secret, switched off, clocks apart, unknown id), so a connection that does not work can be fixed without guessing. The caller is still told nothing.

### Fixed
- The **Copy** button for a new secret no longer shows a tick when the browser could not copy it (plain `http` on another name); it selects the text instead.
- **Administration tabs:** the glass panel behind them stopped part-way and the last tabs floated outside it, with a scrollbar underneath. They now wrap onto a second line on wide screens, and on phones they
  swipe sideways with the current one in view.
- The same defect in the dialogs that scroll (new board, board settings and help, equipment forms) and in the scrolling tables (audit trail, Microsoft 365 lists, equipment history, rooms): the panel now stays put
  while its content scrolls.

## 0.1.11 (2026-12-22)

### Added
- **Connected apps:** the company's other apps can show a person in the Hub that something waits for them there, through a signed endpoint (`POST /integrations/alerts`), set up in
  *Administration → Settings → Connected apps*. The notice (title, date, link) shows under the header, in My day, in the bell once and in the daily summary; *Not today* closes it until tomorrow; it
  is deleted when the app says so, or 14 days after the app last confirmed it. The training system ([edu-cate-ees](https://github.com/SilenceWF/edu-cate-ees)) sends "training is due" notices this way.
  [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md)
- **Daily email summary** (off until a person switches it on): once a day from their chosen hour, what arrived in the bell and is unread, and what other apps say waits; nothing when there is nothing to say.
  Weekdays only by default. New scheduled job `notifications:digest`.
- **More from the ⌘K box:** `office` / `remote tomorrow` / `away friday`, `who is in`, `i'm here` (room check-in), `pause` / `mute 4h` / `resume`, `daily summary on/off`, `new starter`, `where i work`,
  `notification settings`, and `expect visitor … tomorrow until friday` (a pass for several days). English and Greek.
- New notification kind *Notices from other apps* (bell and phone). Privacy notice, *My data*, anonymising and backups cover the notices.
- Migration `0001_08_20` (`connected_apps`, `app_alerts`): run `php artisan migrate` after updating.

## 0.1.10 (2026-12-22)

### Added
- **Release zip:** `mon-o-lith-<version>.zip` (about 40 MB) with the PHP libraries and the built CSS and JavaScript inside, so a server needs **PHP 8.3 and a web server, nothing else** (no Composer, no Node), plus a
  SHA-256 checksum. Made by `scripts/build-release.sh` from the files in git (a company pack of yours can never end up in it), which also unpacks the zip and proves it runs. [docs/INSTALL.md](docs/INSTALL.md)
- **Docker images**, for amd64 and arm64, built when a version is tagged: `ghcr.io/<owner>/mon-o-lith` (production, what `docker-compose.yml` builds) and `ghcr.io/<owner>/mon-o-lith-demo`.
- **Try it in a minute:** `docker run --rm -p 127.0.0.1:8000:8000 ghcr.io/silencewf/mon-o-lith-demo` starts one container with SQLite and the fictional company, with bookings, a visitor, a contractor's pass, a banner,
  colleagues in the office, a laptop on loan and a new starter's checklist already in it (`DEMO_LOCALE=el` for Greek). The same without Docker: `php artisan hub:demo --sample`.
- `php artisan hub:demo` sets up the fictional company and **refuses a Hub that already has a company or people**, because the demo's people share a well-known password.
- **Release workflow** (`.github/workflows/release.yml`): pushing a tag `vX.Y.Z` builds the zip and the images, tries the demo over HTTP and publishes a GitHub release with notes from the changelog. [docs/RELEASING.md](docs/RELEASING.md)
- CI now also builds both images and tries the demo on every push to `main` and every pull request.

### Changed
- The Dockerfile has three stages (`base`, `demo`, `runtime`); the last one is the production image on purpose, so that a plain `docker build .` and `docker-compose.yml` never make the demo (a test guards this).
- The README starts with "Try it in a minute"; the quick start says "from source".

## 0.1.9 (2026-12-22)

### Added
- **New-starter checklists** ([docs/ONBOARDING.md](docs/ONBOARDING.md)): *Administration → New starters* holds templates (one for everybody, one per department) made of steps; starting a
  checklist for a person (*New starters* page) copies the templates that apply to them, with a due day for every step. Each step belongs to the new colleague, their manager or whoever
  holds a role (HR, IT…). People see what waits for them on the page and on the home page, and everybody is told **once**, when the checklist starts, how many steps are theirs.
- **Linked to equipment and rooms:** an equipment step is done by itself once the person holds an item of that kind (taken or handed over in Equipment); a room step has a button that
  books the room for that day and time, and is open again if the booking is cancelled.
- **In the company pack:** `onboarding.yaml` (templates matched by key, validated by `pack:validate`); the demo pack has two templates and an HR role.
- New permissions `onboarding.use` (employee, manager, auditor by default) and `onboarding.manage` (nobody by default but administrators and the demo's HR role): run
  `php artisan migrate` and `php artisan hub:sync-roles`. New notification kind *New-starter steps* (see notification settings).
- Finished checklists are deleted 180 days after they were finished (30–730, *Administration → Privacy and data*), unfinished ones 180 days after their first day; they are in the privacy notice, in
  *My data* (your own checklist) and are deleted when a person is anonymised. Policy reading and training are **not** recorded here: a step can link to the training system.

## 0.1.8 (2026-12-22)

### Added
- **Where I work:** a voluntary "in the office / remote / away" that each person sets for themselves, for today and up to two weeks ahead (`/presence`, and one tap
  on the home page). Colleagues see a small tag for today on the **Colleagues** page, can filter by where people are, and the home page counts how many said
  they are in the office. [docs/PRESENCE.md](docs/PRESENCE.md)
- New permission `presence.use` (employee, manager and auditor by default; run `php artisan migrate` and `php artisan hub:sync-roles`). Nobody holding it means the feature is invisible.
- Built to be harmless on purpose: only you can set it, saying nothing is never shown as absent, nothing is detected, no history (each day is deleted overnight by
  `presence:purge`), no report or per-person count, nothing in the audit trail. It is in the privacy notice (consent, until the end of the day) and in *My data*.

### Fixed
- The backup tests used the UTC date where the company's local date is meant, so they failed between 22:00 and 24:00 UTC (after midnight in Athens). Only tests were affected.

## 0.1.7 (2026-12-21)

### Added
- **Notification settings** (*Notification settings* under the bell and in the personal menu): for each kind of notice (reminders, room bookings, check-in, rooms given
  away, arrived visitors, overdue equipment, deadlines, board comments, announcements) every person chooses the **bell**, the **phone** and, for bookings, **email**.
  What costs somebody something (a room given away, overdue equipment, deadlines, their own reminders) always stays in the bell.
- **Pause the phone** (1 h, 4 h, until tomorrow morning) and **quiet hours** (also over midnight). They hold back only the phone: nothing is lost, it waits in the bell.
- **Company defaults in the pack:** `notifications.defaults.<kind>.<bell|push|mail>` says where people start; checked by `pack:validate`.
- **Room booking decisions also in the bell:** approved, rejected or cancelled by someone else (before, only email).
- [docs/NOTIFICATIONS.md](docs/NOTIFICATIONS.md)

### Changed
- **Comments on boards are no longer pushed to phones unless a person asks for it** (they stay in the bell). The company can change the start in the pack.
- The booking email to the owner can now be switched off by the owner; with it off they still see the decision in the bell. The people who decide still get theirs.
- Phones are reached through a proper notification channel instead of a listener (`App\Notifications\HubNotification`, `PushChannel`); custom notifications should extend it.

## 0.1.6 (2026-12-21)

### Added
- **Passes for several days:** *Expect a visitor* has a *Last day* (and *Monday to Friday only*): a contractor gets **one ticket and one QR code for
  the whole pass**, the host sees one card with the days left, the front desk checks them in day by day. A pass is edited (extended, shortened) and
  cancelled as a whole ("Cancel the rest"); it counts once towards the limit of 100, and covers at most 62 days. Forgetting a visitor
  removes every day of their pass.
- **Visitor badges:** *Badge* on the front desk and *Print all badges* for the day open a print page (90 × 60 mm card, or an A4 sheet) with name,
  company, host, the day or range, the badge number, the short code and the QR code of the ticket. Never plate, phone or notes.
- **Site safety briefing** (optional, off until written): a text per language in *Administration → Settings → Company* (`company.visitor_briefing`),
  shown on the ticket with an "I have read the briefing" button, or marked as given at the front desk. A changed text asks again. Only that, when and how it
  was acknowledged is kept, with the visit. It is a site-safety briefing, not a policy acknowledgement (those stay in the training system).

### Changed
- Migration `0001_08_17`: pass columns and briefing columns on `visitors`; the ticket token is no longer unique (the days of a pass share it).
- Search, the privacy search and the leaver checklist show a pass once.

## 0.1.5 (2026-12-21)

### Added
- **Evidence file** from *Administration → Audit trail*: every entry of the selection with everything its hash covers (JSON lines). `php artisan audit:verify-file <file>`
  checks it **without the database**: every hash, and the links between entries that follow each other; a change, a removed entry, a reordering or a
  truncated file is reported. The file's SHA-256 is written into the trail, so the file handed out can be matched to the `Audit trail exported` entry.
  A script that checks it with Python only is in [docs/AUDIT.md](docs/AUDIT.md).
- **Printable report** of a selection (entries per area, most active people, and a statement that the whole chain was checked just now) and an
  **access review** (everybody who can sign in, departments, roles, last sign-in, flags for 90 days without sign-in and for deactivated people who still hold
  roles, what each role allows, a line to sign), as print-to-PDF pages and as CSV. Both are recorded in the trail.
- **Period buttons** (this month, last month, last quarter, this year) and a **person** filter that finds what somebody did and what was done to them.

### Changed
- The Excel and CSV exports are written to a file first so that their SHA-256 is recorded in the trail too (`Audit trail exported` entries carry `sha256`).

## 0.1.4 (2026-12-21)

### Added
- **Announcements:** a short notice shown as a banner under the header on every page, for everybody or for chosen departments, with dates, three
  levels (information, warning, urgent), an optional link, closable or not, and optionally also announced once by the bell and on phones.
  *Administration → Announcements* (permission `announcements.manage`). A closed banner stays closed for that person only; old notices are
  cleaned up with the nightly privacy job; what a person closed is part of their downloadable data. [docs/ANNOUNCEMENTS.md](docs/ANNOUNCEMENTS.md)
- A design (not built) for letting the training system alert people through the Hub without the Hub holding any training or acknowledgement
  data: see the end of the announcements guide.

### Changed
- Policy acknowledgements ("read and understood") are deliberately **not** in the Hub: they belong in the training system, the single record for ISO 27001.

## 0.1.3 (2026-12-21)

### Added
- **Room check-in and no-show release.** A room can ask for a check-in (*Rooms → Rooms → Check-in*, or `checkin_minutes` in `rooms.yaml`): from
  ten minutes before the start, someone confirms the meeting is on (a **Check in** button in My bookings and on the home page, or the **QR sticker
  on the door**); if nobody does within the grace period the booking is released, the booker is told, and the room is free again. A reminder
  comes when the meeting starts. Bookings made late get their grace from when they were made; one occurrence of a series is released on its own.
- **Door stickers** (*Rooms → Door stickers*): one printable QR code per room with a secret that can be replaced. Scanning a **free** room offers a
  walk-in booking from now (30, 60 or 90 minutes, what fits). The tablet at the door shows the same QR code and the wait.
- `rooms:release-no-shows` (every minute) in the scheduler and on the Health page. [docs/ROOMS.md](docs/ROOMS.md)

## 0.1.2 (2026-12-21)

### Added
- **Backup and restore.** `php artisan hub:backup` makes one zip with the database (as plain JSON per table, so it moves between SQLite and
  MySQL), the uploaded files, your company pack and a manifest with a checksum of every entry; the new archive is read back and checked
  before it is reported as done. `BACKUP_PASSWORD` encrypts it (AES-256), `BACKUP_COPY_TO` makes a second copy, `BACKUP_KEEP` says how many to
  keep, `BACKUP_ENABLED=true` runs it every night at 01:30. `.env` is only included with `--with-env` and only in an encrypted archive.
- `php artisan hub:restore <file>` checks the archive (`--dry-run` changes nothing), refuses one from another version, takes a safety backup
  of what is there, rebuilds the tables, loads the rows and files, verifies the audit trail and puts the Hub back online. It works on an
  empty database, so it also restores onto a new server. The old `.env` is never applied by itself.
- **Erasures survive a restore.** Anonymised people and erased visitors are written to a small list of numbers (no personal data) outside the
  database; a restore repeats them and runs the retention jobs, so people deleted since the backup do not come back.
- **Administration → Backups:** the list, *Back up now*, download (recorded in the audit trail). Restoring stays on the command line.
- The Health page and `hub:doctor` warn when the newest backup is older than 3 days, missing, or not encrypted; Health lists the nightly job.
- [docs/BACKUP.md](docs/BACKUP.md), including a restore drill.

## 0.1.1 (2026-12-21)

### Added
- **`php artisan hub:doctor`:** checks the installation from the command line (PHP and extensions, `.env`, application key, folders, built
  assets, database and pending migrations, company pack, scheduler, mail, sign-in, monitoring, logs) and says how to fix each problem.
  Exit code 1 when something is broken (`--strict` also for warnings, `--json` for monitoring).
- **Leaver checklist:** on *Privacy and data*, each person who left shows what they still hold (equipment on loan, visitors they announced,
  room bookings to come, shared boards). Deactivating a person and the *Anonymise* confirmation say the same.
- **Greek quickstart** ([docs/QUICKSTART.el.md](docs/QUICKSTART.el.md)).
- The version (from this file) is shown by `hub:doctor` and `/health`.
- CI can be started by hand (`workflow_dispatch`).

### Changed
- A visitor's ticket page now uses a clean page (logo, language, ticket) instead of the whole app around it. Signed-in staff keep the app.
- `/health` answers before a company pack is installed (monitoring no longer gets a redirect to the setup screen).

### Fixed
- CI never ran the code: the repository uses SHA-256 object ids, which `actions/checkout@v4` cannot fetch, and the pack validation step ran on
  an empty database. Both fixed; the first green run is on this version.

## 0.1.0 (2026-12-21)

The first tagged release: a complete, running Hub for a company, in English and Greek.

### Added
- **Privacy tools (GDPR):** retention periods an administrator can change (visitors, notifications, unused notification devices),
  people who left are anonymised automatically after a period (default 12 months, can be switched off) or by hand, everybody can
  download their own data (`/me/data`), a public privacy notice generated from the live settings (`/privacy`), a person's or a
  visitor's data on request, and an audit trail written without names, emails or full IP addresses. [docs/PRIVACY.md](docs/PRIVACY.md)
- **Visitor invitations:** a ticket page with a QR code and a short code, emailed to the visitor (replies go to the host) or copied;
  the front desk scans the QR with a phone or types/scans the address or code to jump to the visit. The visitor's email is removed
  after the day of the visit. [docs/VISITORS.md](docs/VISITORS.md)
- **Health page:** whether the scheduler runs and each job's last result, a token-protected `/health` for monitoring and a banner
  for administrators when something is late. [docs/HEALTH.md](docs/HEALTH.md)
- **Search from ⌘K** (colleagues, rooms, equipment, boards, visitors, your own to-dos), a **colleagues** page, **My day**, quick
  actions that **book a room** or **announce a visitor**, and **Snooze / Done** buttons on push notifications.
- **`php artisan pack:new <name>`** creates a valid company pack from the skeleton; [docs/QUICKSTART.md](docs/QUICKSTART.md),
  [docs/TRANSLATING.md](docs/TRANSLATING.md), a language-files test, issue and pull request templates, a code of conduct.
- Installable web app (PWA) with web push, digital signage (wall displays), visitors at the front desk, equipment and vehicles with QR
  stickers and deadline reminders, boards (an infinite canvas with comments, votes and a laser pointer), five visual styles, the
  planner (to-dos and reminders) and meeting rooms with drag-to-book calendars.

### Changed
- Entries in the audit trail now hold numbers instead of names/emails and a shortened IP address (`AUDIT_IP=full` restores full
  addresses). Entries written before this change cannot be altered (the audit trail is append-only by design) and may still hold
  emails or full addresses.
- `VISITORS_RETENTION_DAYS` is now only the default for the visitor retention period; administrators change it in the Hub.

### Fixed
- A Hub updated with `git pull` but without `composer install` no longer fails on every page; the optional parts (push, QR, icons)
  switch themselves off and **Administration → Health** says what to install.
