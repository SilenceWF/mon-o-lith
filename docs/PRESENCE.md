# Where I work: voluntary office / remote / away

A small, **voluntary** way for colleagues to find each other: each person can say, for today and the next two weeks, whether they are
**in the office**, **remote** or **away**. Colleagues see it on the **Colleagues** page and, as a count, on the home page.

## For people (permission `presence.use`)

* **Home page → "Where are you today?"**: one tap for today; tap the same answer again to take it back. It also says how many
  colleagues said they are in the office today, with a link to see who.
* **Where I work** (`/presence`, linked from the widget and the Colleagues page): the next 14 days, one answer per day.
  *Take back all my answers* removes everything at once.
* **Colleagues → "Where today"**: next to each name, a small tag for what they said about today (nothing if they said nothing), and a filter
  "In the office / Remote / Away" to see who is where.

## What this deliberately is not

The point is to let people choose to share, so there are rules that the code keeps and the tests check:

* **Only you can set it**, and only if you want to. Not a manager, not an administrator, not the front desk.
* **Saying nothing is never shown as "absent".** People who said nothing simply have no tag.
* **Nothing is detected or inferred**: not the network, a badge, a device, a calendar or a room booking.
* **No history.** A day is deleted overnight after it has passed (`presence:purge`, part of the scheduler, 03:50). There is no log, no report, no
  count per person, no export for managers, and changes are not written to the audit trail (that would be a list of whereabouts).
* **Only totals** are computed (the home page count); per-person answers are shown only for the day they are about.
* It is **not an attendance or time record** and must not be used as one. The Hub does not and cannot say who worked when.

If your company wants attendance recording for legal reasons, that is a different system with its own legal basis; do not use this for it.

## For the company

* It is part of the default roles: **employee, manager and auditor** hold `presence.use`; the demo pack's front desk does not. Take the permission off
  a role in **Administration → Roles** (or give it to others) to decide who takes part. **If nobody holds it, the feature is invisible.**
  People without it see no tags, no filter and no widget, even if colleagues have answered.
* After updating an existing Hub, run `php artisan migrate` and `php artisan hub:sync-roles` (the usual update steps).
* In the privacy notice (**/privacy**) it is listed as something people choose to share, with the legal basis *consent*, kept until the end of the day.
  In **My data** a person gets their own upcoming answers. When somebody is anonymised, their answers are deleted.

## For developers

`App\Services\Presence\Presence` (`set`, `toggle`, `plan`, `forPeople`, `counts`, `purge`), the model `App\Models\Presence` (table `presences`, one row per
person and day), the module `App\Modules\Presence\PresenceModule` (permission, widget `presence-today`, `presence:purge`).
