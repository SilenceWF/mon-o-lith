# Privacy and personal data (GDPR)

The Hub is an internal tool, so it holds personal data about your own people (and a few details about visitors).
This page says what it keeps, for how long, and what tools it gives you for the usual GDPR requests.

> **Not legal advice.** The Hub gives you the tools and sensible defaults. Your organisation, with its data
> protection officer (DPO), is the controller and decides the legal basis and the periods. Please have your DPO
> read the defaults below.

## What the law says about periods

The GDPR gives **principles**, not fixed numbers. The one that matters here is *storage limitation* (art. 5(1)(e)):
keep personal data no longer than necessary for the purpose. There is no statutory "90 days" or "12 months".
So the Hub's defaults are **its own conservative choices**, short, and all of them can be changed by an administrator
in **Administration → Privacy and data**.

| What | Default | Range | Why |
|---|---|---|---|
| Notices from other apps (title, date, link; no results or history) | as long as the other app says it is open, at most 14 days after it last did | fixed | Only to remind the person. |
| New-starter checklists (the steps made for a person and what was ticked) | 180 days after it was finished, or after the first day if never | 30–730 | A checklist is only useful while somebody joins. It is not an assessment. |
| Visitor records (name, company, phone, plate, whether the site safety briefing was read…) | 90 days after the visit | 7–365 | Needed to welcome the visitor and for building safety, not for long. The invitation email address is removed the day after the visit. |
| Notifications in the bell | 90 days | 7–730 | Convenience only. |
| Notification devices not used | 90 days | 30–365 | A browser that has not used the Hub in months is gone. Active devices renew themselves. |
| People who left: anonymised after | 12 months | 0–120 (`0` = never automatically) | Time for handovers, final reconciliations and last questions. |

Everything is applied by the scheduler every night (`privacy:prune`, `privacy:anonymise-leavers`,
`visitors:purge`; see [HEALTH.md](HEALTH.md)). If the scheduler is not running, nothing is deleted. The Health page
tells you.

## What is kept, and what is not

The full table (what, why, legal basis, how long) is shown to everybody on **/privacy** (also linked in the footer) and to
administrators on **Administration → Privacy and data**. It is generated from the live settings, so it never goes out of date.
The legal bases it lists are *suggestions*; your DPO decides.

- **Meeting room bookings, equipment and vehicle history, shared boards and their comments** are business records.
  They stay, and stop naming the person once that person is anonymised.
- **To-dos, reminders, personal boards, notification devices, notifications, sessions** are personal and are deleted
  when a person is anonymised.
- **The audit trail** cannot be edited (that is its purpose). So it is written with as little personal data as possible:
  numbers instead of names or emails, a short code (a keyed hash) instead of the address typed in a failed sign-in, and the IP
  address shortened (`203.0.113.77` → `203.0.113.0`). Set `AUDIT_IP=full` or `AUDIT_IP=none` in `.env` if your policy differs.
  *Entries written by earlier versions of the Hub may still hold emails or full addresses and cannot be changed afterwards*. A test or
  demo database can simply be re-created. For production, ask your DPO whether that history matters to you.

## The requests people make

| Request | How |
|---|---|
| "What do you have about me?" (access, portability, art. 15 and 20) | **/me/data** (user menu → *Privacy and my data*) downloads a JSON file with the person's own data. It leaves out other people's data and secrets (passwords, device keys). |
| Somebody asks you, not the Hub | **Administration → Privacy and data → A person's data on request**: find them and download the same file. Each download is recorded in the audit trail. |
| A visitor asks to be forgotten | **Administration → Privacy and data → A visitor's data on request**: find the record (name, company or email) and delete it now. |
| "Delete me" (erasure, art. 17) | Deactivate the person (**Administration → People**), then **Anonymise** on the Privacy page. Or wait: it happens by itself after the period. It cannot be undone. |
| People who leave | Deactivating (or the Entra sync doing it) starts the clock. Reactivating stops it. |

**Before you anonymise:** under *People who left*, each person shows what they still hold: equipment on loan, visitors they announced, room
bookings still to come, shared boards they own. The same reminder appears when you deactivate somebody, and the confirmation of
**Anonymise** repeats it. Nothing blocks you (a legal request must not wait for a laptop), but visitors they hosted are deleted with them
and an open equipment loan stays open under "Former employee" until someone records the return.

**What anonymising does:** the account stays as "Former employee 123" with no email, job title, profile, language or
sign-in; the person's to-dos, reminders, notification devices, notifications, sessions, board presence, group and
department links, hosted visitors and personal boards are deleted. Bookings, equipment history and shared boards
remain, no longer tied to a name. The act is recorded in the audit trail (by number).

## Setting it up

1. **Administration → Settings → Data protection contact** (or `company.privacy_contact` in `pack.yaml`, plain text such
   as an email): shown on the privacy notice. It falls back to the contact email.
2. Make sure the scheduler runs (see [HEALTH.md](HEALTH.md)).
3. Have your DPO review **Administration → Privacy and data**, change the periods if their policy differs, and decide
   whether the legal bases suggested there fit.
4. For the application log, rotate it: set `LOG_CHANNEL=daily` and `LOG_DAILY_DAYS=14` in `.env` (the log can contain
   addresses and names when something fails).
5. **Backups** hold deleted data until they expire: keep `BACKUP_KEEP` in line with your policy and encrypt them (`BACKUP_PASSWORD`).
   A restore repeats the erasures made since the backup (anonymised people, erased visitors) so they do not come back; see [BACKUP.md](BACKUP.md).

## Not covered

The Hub does not decide for you: records of processing (art. 30), data processing agreements, impact assessments,
how long the *email* system keeps messages, or what the external helpdesk keeps. The inventory on the Privacy page is a
good starting point for the first of these.
