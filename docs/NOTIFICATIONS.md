# Notifications: what the Hub tells people, and how

Everything the Hub tells a person can reach them in up to three ways, and **each person chooses for each kind of notice**:

| Way | What it is | Needs |
|---|---|---|
| **Bell** | The list under the bell icon at the top. Silent; always there when the Hub is open. | Nothing. |
| **Phone** | A message on the phone or computer, even when the Hub is closed. | The Hub on an `https` address, and the person switched on *Notifications on this device* in their menu ([PWA.md](PWA.md)). |
| **Email** | A message to the work address. Only for room bookings (the reminders email is per reminder). | The Hub's email set up (Administration → Settings → email). |

People find their own page under the bell (*Notification settings*) or in their menu: **/notifications/settings**.

## The kinds

| Kind | Bell | Phone | Email | Always in the bell? |
|---|---|---|---|---|
| `reminder`: a reminder you set comes due | on | on | per reminder | **yes** |
| `booking_update`: your booking was approved, rejected or cancelled by someone else | on | on | **on** (also confirms a booking you made, with a calendar entry) | no |
| `checkin_reminder`: your meeting started and nobody checked in | on | on |  | no |
| `booking_released`: nobody checked in, the room was given away | on | on |  | **yes** |
| `visitor_arrived`: a visitor you expected was checked in | on | on |  | no |
| `asset_overdue`: equipment you borrowed is overdue | on | on |  | **yes** |
| `asset_deadline`: insurance, service, inspection due for items you look after | on | on |  | **yes** |
| `board_comment`: a comment on your board or an answer to you | on | **off** (the noisy one) |  | no |
| `announcement`: a company notice that asked to be announced | on | on |  | no |
| `app_alert`: another app says something waits for you ([connected apps](INTEGRATIONS.md)); the notice stays in the Hub either way | on | on |  | no |

A person sees only the kinds they could ever receive (no visitors section without the visitors permission).
Kinds marked "always in the bell" cannot be switched off there: they are about something that costs somebody something
(a room given away, equipment not returned) or that the person set up themselves. Everything else may be switched off,
all the way to silence.

## Quiet hours and pausing the phone

On the same page:

* **Pause the phone** for 1 hour, 4 hours or until tomorrow morning (07:00), and **resume** any time.
* **Quiet hours** every day, such as 22:00 to 07:00 (they may run over midnight), in the company's time zone.

These hold back **only the phone**. Nothing is lost or delayed: what would have buzzed waits in the bell (even when the person had
turned the bell off for that kind). Emails are not affected.

## Daily email summary

Off until a person switches it on (same page, or `daily summary on` in the ⌘K box). Once a day, from the hour they choose (06:00–20:00,
company time), and on Monday to Friday only unless they untick that: one email with what arrived in the bell since the last one and is
still unread, and what another app says is waiting. **Nothing is sent when there is nothing to say.** It needs the Hub's email to be set
up; if sending is off, it is tried again when it is on. The scheduler runs `notifications:digest` every hour (watched on the Health page).

## What stays the same

* The banner of an announcement is shown on the page whatever people choose here; only the extra "ping" is a choice.
* The room's contact and the people who decide on a booking still get their emails (they are addresses, not personal choices).
* Notices to **visitors** (the invitation) are not part of this: they are not people of the Hub.

## For the company: where people start

In your pack, optionally say where people **start off**; each person can change it on their own page:

```yaml
notifications:
  defaults:
    board_comment: { push: true }     # comments on boards also on the phone
    booking_update: { mail: false }   # no booking emails unless somebody asks for them
```

Kinds: `reminder`, `booking_update`, `checkin_reminder`, `booking_released`, `visitor_arrived`, `asset_overdue`, `asset_deadline`,
`board_comment`, `app_alert`, `announcement`. Channels: `bell`, `push`, `mail` (only `booking_update` has an email). A wrong name is refused by
`php artisan pack:validate` with a message saying what is wrong, and an essential kind cannot be set to `bell: false`.

## Personal data

A person's choices are kept in their own preferences (a few words per change; only what differs from the starting point), are part of
**My data** (the download), and are removed when the person is anonymised. No separate list of who switched off what exists.
The list in the bell is deleted after the retention period, see [PRIVACY.md](PRIVACY.md).

## For developers

A notification extends `App\Notifications\HubNotification`, sets `const KIND` to a key of `App\Services\Notifications\Kinds`, and writes
`toArray()` (bell and phone share it) and optionally `toPush()` (buttons). Which of bell, phone and email it uses comes from
`App\Services\Notifications\Preferences::channels()`; do not hard-code `via()`. A new kind goes into `Kinds::all()` with its starting
points, its permission and `essential`, plus its name and hint in `lang/*/notifications.php`.
