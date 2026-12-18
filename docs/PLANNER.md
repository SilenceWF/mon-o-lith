# Planner: to-dos and reminders

Every signed-in person has a private planner (permission `planner.use`, given to employees, managers and auditors by
default). Nobody else, administrators included, can see or change someone's items: every screen and every query is
scoped to the signed-in person.

## To-dos

A title, optional notes, an optional due date and an "important" flag. They are grouped as Overdue, Today, Upcoming and
No date; finished ones are kept under "Done" until cleared. Limit: 500 open to-dos per person.

## Reminders

A title, a date and time (typed in the company's time zone, stored in UTC), optional notes, and a repeat: once, every
day, every weekday, every week or every month. A reminder comes due once; it then lands in the **bell** in the top bar
(and in an email too, if the person ticked "Also send an email" and **Admin → Settings → Email** is switched on).

- Repeating reminders keep their wall-clock time across the change to and from summer time (09:00 stays 09:00).
- "Every month" on the 31st lands on the last day of shorter months and returns to the 31st.
- If the scheduler was not running, a repeating reminder is delivered once for the missed time and moves on to the next
  one in the future; it does not fire once per missed day.
- A delivered one-time reminder can be snoozed (in an hour, tomorrow 09:00). Limit: 200 waiting reminders per person.
- People who have been deactivated receive nothing.

Delivery is done by `php artisan reminders:dispatch`, which the scheduler runs **every minute** (see "Scheduler" in the
README). Two runs at the same moment cannot deliver the same reminder twice.

## The bell

Shows the person's unread notifications (a badge counts them), opens the item's page when clicked, and refreshes by
itself while the tab is visible. Notifications only ever lead to pages of this site.

## Launcher tile and home

The home page shows a "Today" card (what is due or overdue, and reminders for the next 24 hours). Add the tile with
`kind: native`, `key: planner` in `apps.yaml` (the demo, skeleton and Dryfo packs have it).
