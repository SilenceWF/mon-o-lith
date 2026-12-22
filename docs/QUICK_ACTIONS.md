# The search box: find anything, do quick things

## Finding things

Press **Ctrl + K** (⌘ K on a Mac) and start typing. Besides pages and apps it finds, as you type:

| Group | What is searched | Who sees it |
|---|---|---|
| Colleagues | name, job title, department, work email | everyone with *Find colleagues* (`directory.browse`; employees, managers and auditors by default) |
| Meeting rooms | name and area | everyone |
| Equipment and vehicles | name, tag, sticker code, kind; shows who has it | people who may see equipment |
| Boards | title and description | only the boards you may open (never somebody's personal board) |
| Visitors | name and company | a host sees their own, the front desk sees all |
| To-dos and reminders | title | only your own |

Every word you type has to be found, in any order, ignoring capitals and Greek accents: "μαρια log" finds "Μαρία Νικολάου, Logistics".
A search starts at two letters, shows at most five results per group (best matches first) and waits a moment after you stop
typing. Choosing a colleague opens the **Colleagues** page with their card; the page is also in the menu.

The colleagues' details are name, job title, department and work email only. Remove *Find colleagues* from a role in
**Administration → Roles** to hide the directory from that role.

## Quick actions

Press **Ctrl + K** (⌘ K on a Mac), or tap the search field, and type a sentence instead of a page name. The Hub shows what it
would do; **Enter** does it. Words can be English or Greek, in any case and with or without Greek accents.

| Type | What happens |
|---|---|
| `todo call Maria tomorrow` · `εργασία να πάρω γάλα Παρασκευή` | adds a to-do, with the day if you wrote one |
| `remind me to send the report friday 15:00` · `θύμισέ μου να τηλεφωνήσω σε 2 ώρες` | sets a reminder (a moment is needed: a day, a time or "in 2h") |
| `book 0A tomorrow 10-11 budget review` · `κλείσε αίθουσα 0A αύριο 10-11 σύσκεψη` | **books the room**: the room is found by any word of its name, key or area, the other words are the title |
| `visitor Maria Papadopoulou from ACME tomorrow 10:00` · `επισκέπτης Μαρία Νικολάου από Globex αύριο 11:30` | announces a visitor to the front desk, with you as the host |
| `room tomorrow 14:00-15:30` · `αίθουσα αύριο 10:00` | opens *Find a room* already filled in |
| `new board Q1 planning` · `νέος πίνακας Προγραμματισμός` | creates a personal board and opens it |
| `take laptop` · `return laptop` · `παρε προβολέας` | opens Equipment with the search filled in |
| `office` · `remote tomorrow` · `away on friday` · `γραφείο αύριο` · `τηλεργασία` | says where you work that day ([Where I work](PRESENCE.md)) |
| `who is in` · `ποιοι είναι στο γραφείο` | the colleagues who said they are in the office today |
| `i'm here` · `check in room` · `είμαι εδώ` | checks you in to your meeting's room |
| `pause` · `mute 4h` · `pause phone until tomorrow morning` · `resume` · `παύση` | holds back phone notifications (they wait in the bell) |
| `daily summary on` · `digest off` | switches the daily email summary |
| `new starter` · `where i work` · `notification settings` | opens that page (the first only for people who run onboarding) |
| `expect visitor Carl from Cables tomorrow until friday` | a visitor for several days (a pass) |
| `dark` · `light` · `pastel` · `style cartoon` · `language el` · `ελληνικά` | switches theme, style or language |

## Booking and visitors, in detail

* **Which room:** a word you type fits a room when it is, or starts, a word of its name, key or area (`0A`, `board`, `entrance`).
  Words that fit nearly every room ("room") are ignored. If several rooms fit (`entrance` is 0A and 0B) each is offered; if none
  fits, you are offered *Find a free room* for that time instead.
* **When:** a time is required. `10-11`, `10:00-11:30`, `9-5`, `2 to 3`; one to six without am/pm means the afternoon. With only a
  start the booking lasts an hour. A time that has passed today means tomorrow.
* **What you see before you press Enter:** the room, the title, the day and time, whether it is free (a taken slot is shown as
  "already booked then" and cannot be chosen), and whether the room needs approval (then it is a request, as in the calendar).
  The room's other rules (opening hours, longest booking) are checked when you press Enter and the message says what is wrong.
* **Visitors:** the person and their company are told apart by `from`, `@`, a comma or a dash (`Maria, ACME 10:00`); without one,
  the first two words are the person and the rest the company. The preview shows how it was read. The day is today unless you say.

## What it understands

* **Days:** today, tomorrow, the day after tomorrow (`μεθαύριο`), weekday names (`friday`, `next mon`, `την Παρασκευή`: always
  the coming one, never today), `24/12`, `24/12/2026`, `2026-12-24`, `next week`.
* **Times:** `15:30`, `9:30-10:15`, `3pm`, `at 4`, `στις 10`, and "in" phrases: `in 45 min`, `in 2h`, `σε 30 λεπτά`, `σε 3 μέρες`.
  Without am/pm, 1 to 6 means the afternoon (`at 4` is 16:00), 7 to 12 the morning. Nothing is guessed: what is not understood
  stays in the title.
* A reminder with only a time means the next time the clock shows it; with only a day, 09:00.
* Times are the company's local time (the Hub's timezone setting).

## Good to know

* Only people who may use the thing are offered it: no planner permission, no `todo`; no board permission, no `new board`.
* Plain searching never leaves the browser. A line is sent to the server only when it starts with one of the verbs above
  (or is one of the whole-line commands, such as `dark` or `who is in`), so ordinary typing costs nothing.
* The browser only says *which* suggestion was chosen. The server reads the line again and decides what to create, so a
  forged request cannot create anything the typed line would not.
* Limits: 500 open to-dos, 200 coming reminders per person (the same as the planner pages).

## For module authors

Quick actions live in `app/Services/QuickActions/QuickActions.php`: add a verb to `PHRASES` and a `read<Verb>()` method that
returns the action (`id`, `label`, `hint`, `icon`, `run`, `url`, and a `do` closure). `When::parse()` reads days and times
for you. Add the strings under `ui.quick` in `lang/en` and `lang/el`.
