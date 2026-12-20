# My day

**My day** (second entry in the menu, `/my-day`) is today as one list, built from what the Hub already knows about you:

| Shows | From |
|---|---|
| **Waiting for your decision** (today only) | room booking requests you may approve |
| **Overdue** (today only) | your to-dos past their date, equipment you have that was due back, deadlines (insurance, KTEO…) that ran out on things you look after |
| **Schedule**, in the order things happen | meetings you booked or were booked for (marked "waiting for approval" while they are), visitors you expect with a time, reminders, equipment due back that day |
| **Sometime today** | your to-dos due that day (with a **Done** button), visitors without a time, deadlines falling due that day |

The heading counts what is coming ("2 meetings · 1 visitor · 3 to-dos"). The arrows move to other days (also `?day=2026-12-24`);
the page refreshes itself every minute. Everyone sees only their own: other people's meetings, to-dos and visitors never appear,
and a part you may not use (no planner, no equipment) simply is not there. Deadlines are listed for people who manage equipment.

Each entry opens the page it comes from (the room calendar on that day, your planner, the front desk list, …).
The list is built by `App\Services\MyDay\MyDay`; to add a source to it, add entries there (kind, time, title, detail, url, icon).
