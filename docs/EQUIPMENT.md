# Equipment and vehicles

Who has the laptop, who has the company car, and what is free right now. This is a **log**, not a booking: nothing is
reserved ahead. Somebody takes an item, it shows as in use with their name, and it is free again when it comes back.

## How people use it

- **Overview** (`/equipment`): a tile per kind of item ("4 of 5 free" with a meter; press one to filter), then a card per
  item with its state (Free, In use, Out of service, Overdue), who has it and since when, when it is due back, and for
  cars the destination. **Take** and **Return** buttons appear where the person may use them.
- **Taking**: one small form. Cars ask for a **destination** and the **fuel level**; everything can also have an
  **expected return** (date and time), which is what makes an item "overdue". Laptops and other equipment need nothing
  but the click.
- **I have** (`/equipment/mine`): what the person has now (with a Return button) and what they had before.
- **Returning**: one click; cars ask for the fuel level again, and there is an optional note ("scratch on the screen").
- Everybody who may see the module sees **who has each item**, so people know whom to ask. Titles of nothing else.

## IT and reception

People with the permission *record taking and returning for other people* (by default managers, for the items their
department looks after: set a department on the item) get a **Taken by** list on the take sheet, so IT can record a
laptop handed over at the desk, and a **Record return** button on items other people hold. The history shows who entered
what. Somebody who is not the holder and has no such right cannot return anyone else's item.

## Overdue

When an item with an expected return time is late, its holder gets a notification in the **bell** (and again every 24
hours until it is back). It runs from the scheduler (`php artisan assets:remind-overdue`, every 15 minutes), so the
scheduler must be running (see the README).

## Deadlines: insurance, KTEO, services

**Equipment → Deadlines** (for people who manage the catalogue) lists the dates that run out for each item: *Inspection
(KTEO)*, *Insurance*, *Service*, *Road tax*, *Warranty*, *Calibration* or anything else you name ("Fire extinguisher check").
The list shows what is overdue, what needs attention within a month and what is further away, and the home page's *Equipment
now* shows managers how many need attention.

The Hub reminds people in good time, through the notification bell and, if they switched notifications on, on their phone
(see [PWA.md](PWA.md)): **30, 14, 7 and 1 days before, on the day, and then every week for as long as it is overdue.** Each step
is announced once. Those told are everyone who may manage equipment (`assets.manage`) and whoever has the item right now, such
as the driver of a company car, each in their own language. Retired items are left out.

When it is done, press **Renewed**: it suggests the usual period (a year) from the old date, and the reminders start over for
the new date. The check runs every morning at 07:30 from the scheduler (`assets:remind-deadlines`), which must be running as for
the other reminders. Adding, changing, renewing and removing deadlines is recorded in the audit trail.

## Managing the catalogue

**Equipment → Manage** (permission `assets.manage`, administrators by default): categories (name in each language,
Boxicons icon, kind *equipment* or *vehicle*) and items (name, tag or number plate, category, the department that looks
after it, notes). An item can be marked **out of service** (it cannot be taken until it is back; if it breaks while
somebody has it, they can still return it) or **retired** (it leaves the overview; its history stays). Nothing is ever
deleted, and an item somebody still has cannot be retired.

Items and categories can also come from the company pack: `assets.yaml` (see below).

## Who may do what (permissions)

| Permission | Default for | Allows |
| --- | --- | --- |
| `assets.view` | employee, manager, auditor | See the module, what is free and who has what |
| `assets.use` | employee, manager | Take items and return the ones they have |
| `assets.record_for_others` | manager | Take and return on somebody else's behalf (for items of the department they manage) |
| `assets.history` | manager, auditor | Read the history of who took what |
| `assets.manage` | administrator | Manage categories and items |

## `assets.yaml` in a company pack

```yaml
categories:
  - key: laptops
    name: { el: "Φορητοί υπολογιστές", en: "Laptops" }
    icon: bx-laptop            # a Boxicons name
    kind: equipment            # or vehicle: also asks for a destination and the fuel level
items:
  - { key: lt-001, name: "Laptop Orion 14", tag: "LT-001", category: laptops, department: it }
  - { key: car-01, name: "Fiat Panda", tag: "ABC-1234", category: cars }
```

Items are matched by `key`, so installing the pack again updates them and never removes anything. Tags must be unique.
`department` (optional) is a key from `departments.yaml`. `notes` and `active: false` (retired) are optional too.

An item can bring its dates with it:

```yaml
  - key: car-01
    name: "Fiat Panda"
    category: cars
    deadlines:
      - { kind: inspection, due: 2027-03-01, notes: "KTEO station Peristeri" }
      - { kind: insurance, due: 2027-07-08 }
      - { kind: other, title: "Fire extinguisher check", in_days: 20 }   # in_days counts from the day of installing: handy for a demo
```

`kind` is one of `inspection`, `insurance`, `service`, `road_tax`, `warranty`, `calibration`, `other` (which needs a `title`).
A deadline is added once per item and kind: installing the pack again never puts back a date somebody has renewed since.

## Two people at the same moment

Whether an item is free is decided by the database: an open loan holds the item's id in a column with a unique index, so
a second person's attempt at the same instant is refused with "it is with Ann" instead of being recorded twice.
Returning is claimed the same way. Every take, return and catalogue change is written to the audit trail.

## QR stickers

Every item has a short code of its own (eight characters, no look-alikes such as `0`/`O`) that never changes, even if the tag or the name does. **Equipment → Labels** (for people who manage the catalogue) prints a sheet of stickers: a QR code, the name, the tag and the code, large or small, for everything or one category, with single items switched off if you only need a few. It prints black on white whatever the theme.

Scanning a sticker with the phone camera opens `/equipment/i/{code}`. Visitors are asked to sign in first, then:

- a free item opens its **take** sheet (with destination and fuel for cars);
- an item the person holds opens its **return** sheet;
- an item somebody else holds says who has it, an item out of service says so, and a code that matches nothing (a retired item) says that too.

The QR code is generated on the server as an inline SVG (`bacon/bacon-qr-code`), so it stays sharp at any size and nothing is stored. Stickers carry only the address, never a person's data.
