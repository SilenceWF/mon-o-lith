# Meeting rooms

The Hub's own room booking: a replacement for the old MRBS. Areas (sites) with rooms, a day / week / month
calendar, single and repeating bookings, approvals for rooms that need them, a free / busy board for visitors,
a wall display for the tablet at the door, email with calendar files, and Excel export.

Everything company-specific (rooms, booking types, rules) lives in the company pack (`rooms.yaml`) or is edited
in the app under **Rooms → Rooms** (permission `rooms.manage`).

## Who may do what

| Permission | What it allows |
| --- | --- |
| `rooms.view` | See titles, people and descriptions in the calendar. Without it a person gets the same board as a visitor. |
| `rooms.book` | Book a room and change or cancel one's own bookings. |
| `rooms.book_for_others` | Book on behalf of another person. |
| `rooms.edit_any` | Change and cancel anyone's booking. |
| `rooms.approve` | Approve or reject requests for rooms that need approval. |
| `rooms.manage` | Rooms, areas and booking types; the wall display links; ignores the timing rules (notice, how far ahead, past). Never a clash. |
| `rooms.export` | Download bookings as Excel. |

Default grants: **employee** `view, book`; **manager** `view, book, book_for_others, approve`; **auditor** `view, export`;
**administrator** everything.

### Department-scoped roles

A room can have an **owner department** (`department:` in `rooms.yaml`). A role held *for a department*
("manager of Quality", `manager@quality` in `people.csv`) applies only to the rooms that department owns, so a
Quality manager approves requests for the boardroom and nothing else. A role held for the whole company applies to
every room. Checks are made with `can('rooms.approve', $room)`; see `docs/MODULE_GUIDE.md`.

## What visitors see

Without signing in (or without `rooms.view`) the Rooms page shows a **board**: for each room whether it is free or
busy right now, until when, and today as a bar. It never contains a title, description or name, not even in the
page source. Any attempt to book opens the "Sign in with Microsoft" sheet.

## Bookings

- A booking is on one day, between the room's opening and closing time, aligned to the room's slot size.
- It **holds the room** from the moment it is made, also while it waits for approval (shown dashed). Cancelled and
  rejected bookings stay in the history but free the room. Bookings that only touch (one ends when the next
  starts) do not clash.
- Clashes are checked inside a transaction that holds the room, so two people cannot take the same slot at once.
  The message names the clashing time, never the other booking.
- A booking that has ended cannot be changed (except with `rooms.manage`).

### Room rules (all optional, per room)

| Setting | Meaning |
| --- | --- |
| `hours.open` / `hours.close` | Opening hours in local time. |
| `slot_minutes` | Times must be multiples of this (5, 10, 15, 20, 30, 60). |
| `max_duration_minutes` | Longest booking. |
| `min_notice_minutes` | How long ahead a booking must be made. With `0` the slot running now may still be booked. |
| `max_advance_days` | How far ahead (checked for the first occurrence of a repeating booking). |
| `blocked_types` | Booking types the room refuses ("invalid types" in MRBS). |
| `requires_approval` | Requests are tentative until someone with `rooms.approve` for the room decides. People who can approve book without asking. |

### Moving a booking in the calendar

In the day and week views, drag a booking to another time or room, or drag its bottom edge to change its length. A
dashed outline shows where it would land and turns red when that is not possible. With the keyboard, focus a booking
and press Alt + arrow keys (Up/Down: one row earlier or later; Left/Right: the next room or day), or Alt + Shift + Up/Down
to change its length. Touch screens keep scrolling: use the booking sheet there.

Only people who may edit the booking see the handles, and the server checks everything again exactly as for the booking
sheet (opening hours, notice, clashes, approval). Only time and room change. One occurrence of a repeating booking moves
on its own. Past bookings are locked except for room managers.

## Check-in: giving back rooms nobody uses

The classic problem: a room is booked, nobody comes, and the people who need a room find it taken. A room can **ask for a check-in**
(*Rooms → Rooms → Check-in*, or `checkin_minutes` in `rooms.yaml`; `0` = off, the default; 5 to 60 minutes otherwise).

* **Who checks in:** whoever arrives. Ten minutes before the start, **Check in** appears in *My bookings*, on the home page and on the
  **door page**: a QR sticker next to the door that opens it. Anyone who may book that room can check in (the person it is for, who made it,
  a colleague who gets there first), and it is recorded who did.
* **If nobody does:** at the start the person it is for gets a reminder ("check in before 10:15, or the room is given away"). When the
  grace period is over, the booking is **released**: it is cancelled (it stays in the history as *Released: nobody came*), the person is
  told, and the room is free for anyone. One occurrence of a repeating booking is released on its own; the others stay.
* **A booking made after it began** gets its grace from the moment it was made, so booking a room "now" does not release it at once.
  Bookings waiting for approval are not asked to check in, and rooms with check-in off never release anything.
* **Walk-in:** scanning the sticker of a **free** room offers to take it from now for 30, 60 or 90 minutes (what fits before the next
  meeting and closing time, and the room's maximum). It needs no check-in. Rooms that ask for notice (`min_notice_minutes`) cannot be
  taken on the spot, except by people who manage them.
* **The stickers:** *Rooms → Door stickers* (permission `rooms.manage`) prints one QR code per room. The code is a secret: *New code*
  makes the printed ones stop working (if one was photographed and passed around). A tablet at the door ([above](#the-wall-display))
  shows the same QR code and, while a meeting is waiting to be checked in, until when.
* **The job:** `rooms:release-no-shows` runs every minute from the scheduler (see [HEALTH.md](HEALTH.md)); the Health page lists it
  and shows it *switched off* while no room asks for check-in.

Why a sticker and not only a button? The sticker is proof that somebody is at the door, and a free room can be taken with the same scan.

## Repeating bookings

The rule: every *n* days / weeks / months / years; for weeks, on chosen weekdays; for months, on the same day number
or the same weekday of the month ("the second Tuesday"; the fifth one means the last); ending on a date or after a
number of times (at most 366).

- Dates are generated in **local time** and then converted to UTC, so a meeting at 10:00 stays at 10:00 across the
  summer / winter time changes.
- Months and years without the day (the 31st, 29 February) are skipped.
- Each occurrence is a real booking, so conflict checks and the calendar stay plain SQL. They are made up to 12 months
  ahead; `php artisan rooms:extend-series` (scheduled nightly at 02:45) adds the next ones. Make sure the scheduler runs.
- One clash in the requested range stops the whole request and nothing is created. The nightly extension skips a clashing day instead.
- Changing or cancelling an occurrence asks **this one**, **this and the following**, or **all still to come**. "This one"
  sets it apart from the series. With "following" and "all" each booking keeps its own day; time, room and details change.
  Cancelling from some occurrence on ends the series there.

## Approvals

A request for a room with `requires_approval` is **tentative**. People who may decide (`rooms.approve` for that room) see it
under **Approvals** and in the room's mail (the room's `admin_email`, else the owner department's mailbox). Approving
confirms it, rejecting frees the slot; a note travels with the email. Changing the time or room of an approved booking
asks again (changing only the title does not). For a repeating request they can decide on all waiting occurrences at once.

## The wall display

**Rooms → Rooms → Edit** shows the room's display link. Open it on the tablet at the door: a big *free / busy*,
until when, what is next, and today as a bar; it refreshes itself every 15 seconds and needs no sign-in.

- The link is **signed** and carries the room's **secret**: changing either makes it fail. **Make a new link** replaces the
  secret and ends every link handed out before (an open display notices at its next refresh).
- Meeting titles appear only for rooms with `display_titles: true`. By default the display shows nothing but free / busy.
- Treat the link like a password for that room's status. Do not paste it in public places.

## Email and calendar files

When an administrator has turned sending on (Admin → Settings → email) the Hub emails: a confirmation, a "request received"
note, a request to the people who decide, the decision, and cancellations. Each carries an `.ics` file. Mail is written in the
recipient's language. A mail failure never stops a booking (it is logged). A single booking can also be downloaded as `.ics`
from its details, and `rooms.export` people can download bookings of a date range as Excel from the calendar.

## `rooms.yaml`

```yaml
booking_types:
  - { key: internal, name: { el: "Εσωτερικά", en: "Internal" }, color: "#96CC66" }
  - { key: external, name: { el: "Εξωτερικά", en: "External" }, color: "#6ED9C3", external: true }

areas:
  - key: hq
    name: { el: "HQ - Κεντρικά", en: "HQ" }
    rooms:
      - key: boardroom
        name: { el: "Αίθουσα διοίκησης", en: "Boardroom" }
        description: { en: "Needs approval from Quality" }
        checkin_minutes: 15       # optional: release the booking when nobody checked in within 15 minutes (0 = off)
        capacity: 16
        equipment: [projector, video-conference]
        department: quality          # key from departments.yaml; scoped roles apply to this room
        requires_approval: true
        admin_email: boardroom@example.com
        hours: { open: "08:00", close: "18:00" }
        slot_minutes: 30
        max_duration_minutes: 240
        min_notice_minutes: 60
        max_advance_days: 90
        blocked_types: [external]
        display_titles: true
        active: true
```

Only `key` and `name` are required. Keys are lowercase letters, digits, `-` and `_` and are what installing again matches on, so never change
one that is in use. Installing again updates rooms, areas and types; **nothing is ever deleted** (rooms may hold bookings), and the wall display
secrets are kept. `php artisan pack:install <pack> --validate-only` lists every problem in plain words. Equipment names are free text; common
ones (`projector`, `video-conference`, `whiteboard`, `screen`, `phone`, `speakers`, `air-conditioning`, `catering`) are translated in `lang/*/rooms.php`.

## Audit trail

`booking.created`, `booking.updated`, `booking.cancelled`, `booking.approved`, `booking.rejected`, `room.created|updated|deleted`,
`room.display_link_regenerated`, `room_area.*`, `booking_type.*` (see Admin → Audit trail).

## Coming from MRBS

| MRBS | Here |
| --- | --- |
| Area | Area |
| Room (with capacity, admin email, invalid types) | Room (same, plus rules and equipment) |
| Entry | Booking |
| Type (a letter) | Booking type (name, colour, external flag) |
| Repeat / series | Repeating booking: occurrences are real bookings, edit this / following / all |
| Confirmation status (tentative) | Approval flow with decisions and notes |
| "Export entry" | Add to calendar (`.ics`) |

Rooms start clean: old MRBS bookings are not imported, by decision. Set up the rooms in `rooms.yaml` (or under Rooms → Manage) and book from today.

## Tables

`room_areas`, `rooms` (with the check-in grace period and the secret code on the door sticker), `booking_types`, `room_blocked_types`, `booking_series`, `bookings` (times in UTC; when it was checked in and by whom, or released). Back them up with the database.
