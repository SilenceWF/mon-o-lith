# Visitors

Employees tell the front desk who is coming. The front desk checks people in and out, and the host gets a notification (in
the bell, and on their phone if they switched notifications on, see [PWA.md](PWA.md)) the moment the visitor arrives.

## For employees (permission `visitors.use`)

**Visitors → Expect a visitor.** Name, company, day and time (optional), purpose, car plate (for parking), phone, and a note
for the front desk ("needs a wheelchair-accessible entrance"). You see your own visitors under *Today*, *Coming up* and
*Earlier*, can change or cancel a visit until the visitor has arrived, and are notified when they arrive. Nobody else
except the front desk sees your visitors or the notes.

## For the front desk (permission `visitors.frontdesk`)

**Visitors → Front desk** is the working screen: today's visitors grouped as *Expected*, *On site* and *Left*, with
one-tap **Arrived** (tells the host) and **Left**, **Undo** for a mistaken tap, search by name, company or host, previous and
next day, and **Add visitor** with a *Walk-in* switch for someone who just turned up and was not announced. The desk can also
announce visitors on behalf of any colleague. The page refreshes itself every 20 seconds, so a desk and a host's phone stay in step.

The demo pack has a "Front desk" role (`reception`) and a user `reception@helios-foods.example`. In your own pack, create a
role with `visitors.use` and `visitors.frontdesk`, or tick the two permissions on an existing role in **Administration → Roles**.
Administrators hold every permission.

## On the wall display

Add the **Visitors** slide to a [wall display](SIGNAGE.md) in the lobby to welcome today's visitors by name and company. It
shows only people who are expected or on site today; never who they are visiting, the purpose, the plate or the notes. It is
skipped when nobody is expected.

## Personal data

A visitor record is personal data (name, company, phone, plate). Records are **deleted automatically after 90 days**; change
that with `VISITORS_RETENTION_DAYS` in `.env` (never below 7). The deletion runs nightly (`visitors:purge`, part of the scheduler,
so the Hub's scheduler must be running as for reminders). Arrivals, departures, registrations and cancellations are recorded
in the audit trail by record number only, not with the visitor's details, so the trail itself holds no visitor data.

## Limits

* A person can have at most 100 visitors still to come; a visit can be announced up to a year ahead.
* Employees can announce from today on; the front desk can also write up yesterday's.
* No emails are sent to visitors in this version.
