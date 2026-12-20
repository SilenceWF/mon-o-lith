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

## Invitations with a QR code

Every visit has a **ticket**: a page at a secret address (`/v/…`, 32 random characters) that the visitor opens on their phone, with
a QR code and a short code such as `K7M-2QX`. Nobody has to sign in.

* **Send it by email.** In *Expect a visitor*, fill in the visitor's email, choose the language of the invitation and switch on
  *Send the invitation by email when I save*. The email has the day, the time, where to go, the QR code (as a picture inside the
  message) and a link. **Replies go to the host.** Re-open the visit and save with the switch on to send it again.
* **Or copy the link.** The same sheet shows the ticket link with a *Copy* button, for people who prefer to send it from their own
  chat or mail. This is also what you get when the Hub's email is not set up (Administration → Microsoft 365 / email).
* **At the front desk:** scan the QR code with the phone's camera (the front desk, signed in, gets the visitor's card with a big
  **Arrived** button), or type or scan it into the search box on **Front desk**: a handheld scanner that "types" the address works,
  and so does the six-character code read out over the phone. The Hub jumps to that visit and highlights it, then one tap on
  **Arrived** tells the host. The desk list shows the short code of each expected visitor.
* **What the visitor's page shows:** their own name, the day and time, who they visit, where to go (the address and notes from
  Administration → Settings), the QR code and the short code. **Never** the plate, phone, notes or anyone's email. After the day
  of the visit (plus one day) the ticket says it has expired; a cancelled visit says so.
* **Limits:** by default 30 invitation emails per person per day (`VISITORS_INVITES_PER_DAY` in `.env`), so the Hub cannot be
  used to mail strangers in bulk. Only the host (or the front desk) can send, and not after the visitor has arrived.

**Set up once:** in **Administration → Settings → Company**, fill in *Address for visitors* and, optionally, *Information for
visitors* in each language ("visitors' entrance is on the side street, parking next to the gate"). In a pack these are
`company.address` and `company.visitor_info`, see [PACK_GUIDE.md](PACK_GUIDE.md).

**Why a ticket and not Entra?** Visitors are outsiders; they have no account in your Microsoft Entra directory and should not need
one. Entra signs in *employees* (and can send the email through Microsoft 365). The ticket is a one-time-use style pass:
unguessable, limited to one visit, and it stops working after the visit.

There is no camera inside the Hub: scanning is done by the phone's own camera app or a handheld scanner, so it works on any
device without permissions.

## On the wall display

Add the **Visitors** slide to a [wall display](SIGNAGE.md) in the lobby to welcome today's visitors by name and company. It
shows only people who are expected or on site today; never who they are visiting, the purpose, the plate or the notes. It is
skipped when nobody is expected.

## Personal data

A visitor record is personal data (name, company, phone, plate). Records are **deleted automatically after 90 days**; an
administrator changes that in **Administration → Privacy and data** (7–365 days; `VISITORS_RETENTION_DAYS` in `.env` sets the default).
The visitor's **email address is removed as soon as the day of the visit has passed**: it is only needed to send the invitation. The deletion runs nightly (`visitors:purge`, part of the scheduler,
so the Hub's scheduler must be running as for reminders). Arrivals, departures, registrations and cancellations are recorded
in the audit trail by record number only, not with the visitor's details, so the trail itself holds no visitor data.

## Limits

* A person can have at most 100 visitors still to come; a visit can be announced up to a year ahead.
* Employees can announce from today on; the front desk can also write up yesterday's.
* Invitation emails need the Hub's mail to be set up; without it the ticket link can still be copied.
* A visitor who asks to be forgotten sooner than the retention period: an administrator finds the record in **Administration → Privacy and data → A visitor's data on request** and deletes it.
