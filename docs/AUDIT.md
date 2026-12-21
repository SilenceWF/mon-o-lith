# The audit trail and evidence for auditors

The Hub writes an **append-only, hash-chained trail** of what matters: sign-ins, people and roles changed, rooms and equipment, visitors, backups,
privacy actions, exports. This page explains what it holds, how to find things in it, how to hand evidence to an auditor, and how the auditor can
**check it without trusting the Hub**.

> The Hub gives you records and tools. Whether they satisfy a control (for example ISO/IEC 27001 A.8.15 logging, A.5.18 access rights) is for you
> and your auditor to decide.

## What the trail holds

Each entry says **who** (a number, and the name next to it in screens), **what** (`user.updated`, `booking.cancelled`, `backup.created`…), **about whom or what**,
**when** (UTC; shown in company time), the **IP address** (shortened by default: `203.0.113.0`, see [PRIVACY.md](PRIVACY.md)) and the browser, plus a few facts in
*details* (numbers, never names, emails or message texts). Entries cannot be changed or deleted: the database refuses, and each entry's hash covers
the one before it, so a change anywhere breaks everything after it.

## Finding things: Administration → Audit trail

Needs `audit.view` (the **auditor** role has it, and can change nothing). Filters: free text (action, name, email), the area (the first part of the
action: `auth`, `user`, `booking`…), a **person** (what they did *and* what was done to them), and a period, with buttons for *this month*, *last month*,
*last quarter* and *this year* (company time). *Check now* walks the whole chain.

## Handing evidence over

| What | For | How |
| --- | --- | --- |
| **Evidence file** (`.ndjson`) | The auditor who wants to check the trail themselves | Every entry in the selection with all the fields its hash covers. The file's **SHA-256 is written into the trail** (the `Audit trail exported` entry), so the file that was handed out can be matched to it later. |
| **Report (print)** | The audit folder, the management review | A printable page: the selection, who produced it and when, the number of entries per area, the most active people, and a statement that the whole chain was checked **now**. *Print → Save as PDF*. |
| **Excel / CSV** | Sampling, filtering in a spreadsheet | One row per entry with the hashes in the last two columns. Text that looks like a formula is neutralised. |
| **Access review** | The periodic review of access rights | Everybody who can sign in, their departments and roles (a role for one department says so), last sign-in, and flags for people who have **not signed in for 90 days** or are **deactivated but still hold roles**; then what each role allows, and a line to sign. PDF via print, or CSV. Needs `users.view` too. |

Every export, report and access review is itself an entry in the trail (numbers only).

## Checking the evidence file

On any machine that has the Hub's code:

```bash
php artisan audit:verify-file audit-evidence-2026-12-31-1200.ndjson
```

It recomputes the hash of every entry, and where entries follow each other it checks the link to the previous one, so a change, a removed entry
or a reordering is reported. It prints the file's SHA-256; compare it with the `Audit trail exported` entry. If the selection was filtered (by person,
area or text) the entries are each authentic but the file **cannot show that nothing happened in between**: the report says *a selection*. A selection by
period only is without gaps.

### Without the Hub at all

The hash of an entry is `sha256` of these fields joined by `|` (the previous entry's hash is empty for the first one):

`prev_hash | actor_user_id | target_user_id | subject_type | subject_id | action | metadata as JSON | ip_address | user_agent | created_at`

Empty fields are empty strings; `metadata` is `null` or compact JSON with non-ASCII characters left as they are and `/` written as `\/` (PHP's way). This
Python script checks a file with nothing else installed:

```python
import json, hashlib, sys

prev = None
n = 0
for line in open(sys.argv[1], encoding="utf-8"):
    r = json.loads(line)
    if r["type"] != "entry":
        continue
    meta = "null" if r["metadata"] is None else json.dumps(r["metadata"], ensure_ascii=False, separators=(",", ":")).replace("/", "\\/")
    s = lambda v: "" if v is None else str(v)
    text = "|".join([s(r["prev_hash"]), s(r["actor_user_id"]), s(r["target_user_id"]), s(r["subject_type"]), s(r["subject_id"]),
                     r["action"], meta, s(r["ip_address"]), s(r["user_agent"]), r["created_at"]])
    ok = hashlib.sha256(text.encode("utf-8")).hexdigest() == r["hash"]
    if not ok or (prev is not None and r["id"] == prev["id"] + 1 and r["prev_hash"] != prev["hash"]):
        print("BROKEN at entry", r["id"]); sys.exit(1)
    prev = r; n += 1
print("OK:", n, "entries")
```

(`audit:verify-file` is the reference; the script covers ordinary entries. A very unusual character, such as U+2028 in a detail, is written differently by PHP.)

## Limits worth telling an auditor

* **Entries written before the privacy changes of 0.1.0** may hold names, emails or full IP addresses and cannot be altered (see [PRIVACY.md](PRIVACY.md)).
* The chain proves that entries were **not changed or removed after they were written**. It cannot prove that something that was never logged did not happen, and
  someone with full control of the database *and* the application key could rebuild the whole chain; keep **back-ups** and the **evidence files** you hand out
  outside the server ([BACKUP.md](BACKUP.md)): a file handed out is a fixed point later entries cannot rewrite.
* After a **restore**, the trail is the one in the backup, plus an entry saying so (`backup.restored`). What was logged in between is in the safety backup.
* One file holds up to 50,000 entries; export by period to get more, in parts.
