# Changelog

All notable changes. The Hub follows [Semantic Versioning](https://semver.org). To update, `git pull` (or check out a tag), `composer install`,
`php artisan migrate` and `php artisan hub:sync-roles` (see "Updating an existing Hub" in the README). Before 1.0, a minor version
(0.2, 0.3 …) may change things; read this file first.

## Unreleased

Nothing yet.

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
