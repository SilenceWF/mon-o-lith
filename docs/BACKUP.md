# Backup and restore

A backup is **one zip file** with everything the Hub holds: the database, the uploaded pictures and files, and your company pack.
Make one every night, keep copies away from the server, and **try a restore once before you need it**.

## What is in it, and what is not

| In the backup | Not in it |
| --- | --- |
| Every table of the database (people, roles, bookings, visitors, boards, the audit trail, settings…) as plain JSON, so it does not matter whether the Hub runs on SQLite or MySQL | Sessions (people sign in again), caches, queues |
| `storage/app/private`, `pack` and `public`: board pictures, personal and company backgrounds, logos | The notification icons (made again by themselves), temporary uploads, other backups |
| Your pack folder (`packs/<your-company>`) if it is on this server | The demo pack (it is in the repository) |
| The list of erasures (numbers only, see below) | |
| Only with `--with-env`, and only when encrypted: the `.env` file | |

The zip carries a **manifest** with the version, the date, the database kind and a checksum of every entry. The Hub reads each new
backup back and checks it before it says "done".

## Make one

```bash
php artisan hub:backup
```

It writes `hub-backup-YYYYMMDD-HHMMSS.zip` into `storage/app/backups` (or `BACKUP_DIR`) and keeps the newest `BACKUP_KEEP` (14).
**Administration → Backups** shows the list, makes one on request and lets an administrator download one (every download is recorded).

Put this in `.env` to make it a routine:

```dotenv
BACKUP_ENABLED=true                 # every night at 01:30 (the scheduler must run, see HEALTH.md)
BACKUP_PASSWORD=a-long-passphrase   # encrypts the zip (AES-256). KEEP IT SAFE: without it the backup cannot be opened
BACKUP_COPY_TO=/mnt/nas/hub         # a second copy, on another disk or a network share
BACKUP_KEEP=14
```

* **Encrypt.** The archive holds names, emails, visitors and the audit trail. Without `BACKUP_PASSWORD` it is plain, and the Hub says
  so on the Health page and in `hub:doctor`. Store the passphrase in your password manager, not only on the server.
* **A copy on the same disk is not a backup.** `BACKUP_COPY_TO` is the minimum; better still, copy `storage/app/backups` off the
  server with the tool you already use (rsync, a backup agent, a cloud drive).
* **Keep `.env` safe separately** (or use `--with-env` with a password): `APP_KEY` encrypts some stored settings (for example mail
  secrets), and a restore on another server needs the same key.
* **Health:** the Health page and `hub:doctor` warn when the newest backup is older than 3 days or there is none.

## Restore

A restore replaces **everything** in this Hub with the backup, so it is done on purpose, at the command line, never from the browser.

1. **Check the backup** without changing anything:

   ```bash
   php artisan hub:restore hub-backup-20261221-013000.zip --dry-run
   ```

   It says what the backup contains and refuses it if it is damaged, the password is wrong, or it comes from another version.
2. **Restore it:**

   ```bash
   php artisan hub:restore hub-backup-20261221-013000.zip
   ```

   It asks you to type `restore`. In production add `--force`. The Hub goes into maintenance mode, **takes a safety backup of what is
   there now** (`hub-before-restore-….zip`, so a mistaken restore can itself be undone), rebuilds the tables with this version's
   migrations, loads the rows, replaces the files, and checks that the audit trail still verifies.
3. **Run `php artisan hub:doctor`.**

**Same version.** A backup restores on the version that made it (the manifest says which). To restore an older backup: check out
that version (`git checkout v0.1.2`), `composer install`, restore, then update as usual. A backup from a *newer* version is refused:
update first.

**A new server.** Install the Hub there (QUICKSTART.md steps 1 and 4), do **not** install a pack, copy the old `.env` (or take it from a
`--with-env` backup: the restore saves it as `restored.env` next to the backups and never applies it by itself), then
`php artisan hub:restore <file>`. A backup made on SQLite restores on MySQL and the other way round.

### Erasures survive a restore

Restoring a backup from last week would bring back a person you anonymised yesterday, or a visitor who asked to be forgotten. So the
Hub keeps a small list outside the database (`storage/app/ledger/erasures.ndjson`: "user 12 was anonymised", "visitor 340 was erased",
numbers and dates only, no names), and **a restore repeats those erasures**, then runs the nightly retention jobs again. Two honest limits:

* The list is in the backup too, and is merged with the one on the server, but a restore on a server that never had the list and from
  a backup older than the erasure cannot know about it. Keep backups no longer than your privacy policy allows
  ([PRIVACY.md](PRIVACY.md)): that is what makes erasure real.
* The audit trail is restored as it was in the backup. What was logged in between is lost from the trail (it is in the safety backup).

## The restore drill

Once, before you need it, and again after big changes (a new server, a new version):

1. Take a backup. Copy it to a **spare** machine or folder with a fresh checkout of the same version.
2. `php artisan hub:restore <file> --dry-run`, then the real restore into a throw-away database.
3. Sign in, look at a booking, a visitor, a board with a picture. Run `php artisan audit:verify` and `php artisan hub:doctor`.
4. Write down the date, how long it took and who did it.

A backup that nobody has restored is only a hope.

## Reference

| Command | What it does |
| --- | --- |
| `php artisan hub:backup` | Make a backup (`--no-copy`, `--with-env`, `--password=…`, `--no-password`) |
| `php artisan hub:restore <file>` | Restore (`--dry-run`, `--force`, `--no-safety`, `--password=…`) |
| `php artisan audit:verify` | Check that the audit trail is unbroken (the restore runs it for you) |

| Setting (`.env`) | Meaning |
| --- | --- |
| `BACKUP_ENABLED` | Nightly backup at 01:30 (default off) |
| `BACKUP_PASSWORD` | Encrypt with AES-256 (needs a PHP whose zip library supports it; `hub:backup` tells you if not) |
| `BACKUP_DIR` | Where backups go (default `storage/app/backups`) |
| `BACKUP_COPY_TO` | A second folder each backup is also copied to |
| `BACKUP_KEEP` | How many to keep (default 14), in both places |
