# Health: is the Hub in order?

The Hub does some things by itself, on a timer, and they fail **silently** if the timer stops: reminders and notifications,
alerts for insurance, KTEO and services, notices about overdue equipment, repeating room bookings, and the deletion of old personal
data. That timer is Laravel's *scheduler*, started once a minute by the server.

## The scheduler must run

Linux (cron, `crontab -e`):

```bash
* * * * * cd /path/to/hub && php artisan schedule:run >> /dev/null 2>&1
```

Windows: a scheduled task, every minute, that runs `php artisan schedule:run` in the Hub's folder (see HOSTING_WINDOWS.md).
Docker: the compose file's `scheduler` service does it.

## Administration → Health

For the IT department. It shows:

* **The scheduler**: *running* (a heartbeat job ran in the last 3 minutes), *late* (up to 10 minutes), *not running*, or *has not
  run yet* (a fresh install). The reason and what to check are written next to it.
* **Each job**: what it does, when it last finished, how long it took, and whether that is in order. A job is *late* when it has
  not finished for several times its usual interval, and *failed* when its last run ended in an error (the message is shown).
  Microsoft 365 sync and the nightly backup show *switched off* until you turn them on.
* **The server**: the same checks as Settings → System check (PHP extensions, HTTPS, storage, database, mail, push and QR libraries), and whether a recent, encrypted backup exists ([BACKUP.md](BACKUP.md)).

The page refreshes itself every 15 seconds. People with access to Administration → Settings see a **banner on every page** while
the scheduler is not running, so it cannot go unnoticed.

## Letting a monitoring tool watch it

Set a token in `.env` (`openssl rand -hex 24`):

```bash
HEALTH_TOKEN=<the token>
```

`GET /health` then answers, with the header `Authorization: Bearer <token>` (or, for tools that cannot send headers, `?token=<token>`):

| Answer | Meaning |
|---|---|
| `200` `{"status":"ok"}` | the database answers and the scheduler runs, all jobs in order |
| `200` `{"status":"degraded", "late":[…], "failed":[…]}` | the scheduler runs, but jobs are late or failed (the lists name them) |
| `503` `{"status":"down"}` | the database does not answer, or the scheduler has not run for more than 10 minutes |

Without `HEALTH_TOKEN` the address does not exist (404); with a wrong token it answers 401. It contains no personal data and is not
cached. Point Uptime Kuma, Zabbix, Nagios or similar at it and alert on anything but 200 and `"status":"ok"` (or on a `degraded` word).
