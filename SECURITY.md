# Security policy

The Hub holds the employee directory, roles and permissions, room bookings, visitors and an audit trail that companies use as evidence
(for example in ISO/IEC 27001 audits), so we take security reports seriously, whoever sends them.

## Reporting a vulnerability

Please **do not open a public issue.** Use GitHub's private vulnerability reporting:
[Report a vulnerability](https://github.com/SilenceWF/mon-o-lith/security/advisories/new) (*Security → Report a vulnerability* on the repository).

Include what you found, how to reproduce it (the demo pack is enough: `php artisan pack:install packs/demo`), and what an attacker could do.
We aim to reply within **5 working days**, to tell you whether we agree it is a problem within **15 working days**, and to release a fix
as soon as one is ready and tested. We credit you in the release notes unless you prefer not to be named. Please give us time to fix
before you publish.

**Good-faith research is welcome:** testing your own installation or the demo pack, without accessing other people's data, degrading a
service or sending spam, is fine with us.

## Which versions

The Hub is young: fixes go to the latest version on the default branch (and the latest tagged release, once there is one). Run
`git pull && composer install && php artisan migrate` to update ([QUICKSTART.md](docs/QUICKSTART.md#updating-later)).

## What we consider in scope

* Signing in as, or acting as, someone else; skipping a permission check (every action is checked on the server).
* Reading or changing data of a person, department, room, visitor or board that you may not.
* A visitor's ticket address or a wall display address that can be guessed, or that shows more than intended.
* Changing or deleting the audit trail without `php artisan audit:verify` noticing.
* Cross-site scripting, request forgery, injection, unsafe file upload or download, server-side request forgery.
* Secrets or personal data written where they should not be (logs, audit entries, emails).

Out of scope: problems that need an already-signed-in administrator to do something an administrator is allowed to do; missing
hardening on a server you configured (see below); attacks that need physical access; automated scanner output without a demonstrated impact.

## Hardening checklist for operators

- Run it on your intranet or VPN only, behind HTTPS.
- Set `APP_DEBUG=false` and `APP_ENV=production`.
- Use Microsoft Entra ID sign-in and set `ENABLE_LOCAL_AUTH=false` once SSO works.
- Keep `storage/` outside the web root (the default): attachments are only served after a permission check.
- Run the scheduler and watch **Administration → Health** (or `/health` from your monitoring), see [docs/HEALTH.md](docs/HEALTH.md).
- Back up the database and `storage/app/`; run `php artisan audit:verify` to check the audit trail.
- Rotate the application log (`LOG_CHANNEL=daily`) and keep back-ups no longer than your privacy policy says ([docs/PRIVACY.md](docs/PRIVACY.md)).
- Keep company packs (which hold names and internal details) out of public repositories; `packs/*` is git-ignored here.
- More in [docs/SECURITY_NOTES.md](docs/SECURITY_NOTES.md).
