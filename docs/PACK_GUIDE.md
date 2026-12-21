# Company pack guide

A **company pack** is a folder that makes the Hub yours: name, logo, colours for the light and dark
theme, background choices, departments, roles, the tiles on the home page, people and (with the Meeting
Rooms module) rooms. The engine in this repository stays generic; everything company-specific lives in
the pack.

```
packs/my-company/
├── pack.yaml          required: company, languages, branding
├── departments.yaml   optional: teams
├── roles.yaml         optional: extra roles besides the built-in ones
├── apps.yaml          optional: the tiles on the home page
├── people.csv         roster; at least one company-wide administrator unless the Hub already has one
├── rooms.yaml         optional: meeting rooms (see docs/ROOMS.md)
├── assets.yaml        optional: equipment and vehicles (see docs/EQUIPMENT.md)
├── onboarding.yaml    optional: new-starter checklists (see docs/ONBOARDING.md)
└── branding/
    ├── logo.svg            optional
    ├── logo-dark.svg       optional: the logo for the dark theme
    ├── favicon.ico         optional
    └── backgrounds/        optional: images people can choose as their background
```

Start from `packs/_skeleton` (minimal, commented) or `packs/demo` (a complete fictional example).

```bash
php artisan pack:install packs/my-company --validate-only   # lists every problem, changes nothing
php artisan pack:install packs/my-company                   # installs or updates
```

You can also zip the folder and upload it on the first-run setup screen or in
**Admin → Settings → Company pack**. Installing again **updates** what is there, matched by key
(department key, role key, app key, person email, room key). Bookings, the audit trail and anything
an administrator created by hand are never deleted.

> Keep real packs private. `packs/*` is git-ignored in this repository, apart from `_skeleton` and `demo`.

## Translatable text

Any text shown to people can be a plain string (in `default_locale`) or a map per language:

```yaml
name: { el: "Ποιότητα", en: "Quality" }
```

## pack.yaml

| Key | Required | Meaning |
| --- | --- | --- |
| `format` | | Always `1` for now. |
| `slug` | ✓ | Short id: lowercase letters, digits, `-`, `_`. |
| `version` | | Your own version label, shown in Admin → Settings. |
| `company.name` | ✓ | Short name (header, emails, page titles). |
| `company.hub_name` | | The name of the Hub itself, e.g. `{ el: "Acme Hub", en: "Acme Hub" }`. Defaults to the company name. |
| `company.legal_name` | | Footer and emails. |
| `company.frameworks` | | Optional reference line in the footer, e.g. "Audit trail per ISO/IEC 27001:2022". |
| `company.contact_email` | | Who people contact for help. |
| `company.address` | | Plain text: where visitors should go. Shown on their ticket and invitation. See [VISITORS.md](VISITORS.md). |
| `company.visitor_info` | | Optional notes for visitors, per language, e.g. `{ el: "…", en: "Visitors' entrance is on the side street." }`. |
| `company.visitor_briefing` | | Optional site-safety briefing for visitors, per language (max 1500 characters each), shown on the ticket with an "I have read it" button. Empty means no briefing. See [VISITORS.md](VISITORS.md). |
| `company.privacy_contact` | | Plain text, e.g. an email: who to ask about personal data (your DPO). Shown on the privacy notice. Falls back to `contact_email`. See [PRIVACY.md](PRIVACY.md). |
| `notifications.defaults` | | Optional: where people start off for each kind of notification, `{ <kind>: { bell|push|mail: true|false } }`. See [NOTIFICATIONS.md](NOTIFICATIONS.md). |
| `locales` | ✓ | Interface languages offered, e.g. `[el, en]`. |
| `default_locale` | | Defaults to the first of `locales`. |
| `timezone` | | Defaults to `Europe/Athens`. Times are stored in UTC and shown (and recurring bookings computed) in this timezone. |
| `location` | | `latitude` and `longitude` of the company, e.g. `{ latitude: 37.98, longitude: 23.73 }`. Used only to follow the real sunrise and sunset in the illustrated home header (Pastel and Cartoon). Defaults to the place of the timezone. |
| `branding.logo` | | Path inside the pack (SVG preferred, or PNG). Shown on the glass header in the light theme. |
| `branding.logo_dark` | | Logo for the dark theme. A wordmark that reads on light glass often vanishes on dark glass; without this, `logo` is used in both. |
| `branding.favicon` | | ICO, PNG or SVG. Defaults to the logo. |
| `branding.font` | | `commissioner` (default, includes Greek) or `manrope` (Latin only; Greek falls back to Commissioner). |
| `branding.colors.light.*` / `branding.colors.dark.*` | | See below. |
| `branding.style` | | The look everybody gets until they choose their own in Appearance: `glass` (Liquid Glass, default), `clean` (Modern clean), `minimal`, `cartoon` or `pastel`. Your accent colour and logo stay in every style. |
| `branding.glass.blur` | | How blurred the glass is, 0 to 60 (px). Default 24. |
| `branding.glass.opacity` | | How much of the panel colour is kept, 20 to 95 (%). Default 62. Lower shows more background; keep text readable. |
| `branding.backgrounds` | | Extra background choices, see below. |

A logo uploaded in **Admin → Settings** wins over the pack's and is not replaced when the pack is installed again.

### Colours

Each theme takes any of these keys (6-digit hex). Anything left out keeps the built-in palette
(apricot accent on a deep fig colour).

| Key | Used for |
| --- | --- |
| `primary` | Accent: main buttons, the active dock entry, today marker. |
| `primary_dark` | Hover / pressed accent. |
| `on_primary` | Text on top of the accent. Check the contrast. |
| `header` | The deep colour the default background and dark buttons are built from. |
| `canvas` | Page colour behind the background. |
| `surface` | The glass panels' colour. |

```yaml
branding:
  colors:
    light: { primary: "#0F766E", primary_dark: "#115E59", on_primary: "#FFFFFF", header: "#0B1F3A" }
    dark:  { primary: "#2DD4BF", primary_dark: "#5EEAD4", on_primary: "#042F2E", header: "#0F2A4D" }
```

A flat list (`colors: { primary: … }`) is read as the light theme.

### Backgrounds

People choose their own background in **Appearance** (the brush in the top bar): the built-in gradients,
the company's own choices from the pack, a plain colour, or a picture they upload. The pack adds the
company's choices and picks the starting one:

```yaml
branding:
  backgrounds:
    default: harvest                       # a key below, or a built-in one; people start with it
    gradients:                             # 2 to 5 hex colours blended into a soft mesh
      - { key: harvest, name: { el: "Σοδειά", en: "Harvest" }, colors: ["#F59E0B", "#0B1F3A", "#16A34A"] }
    images:                                # jpg, png, webp or svg inside the pack
      - { key: factory, name: { en: "Factory" }, file: branding/backgrounds/factory.jpg }
```

Keys are lowercase letters, digits, `-` and `_`. Prefer images that stay calm behind text (the glass
blurs them and people can dim them), and keep each under about 500 KB.

## departments.yaml

A list of teams. They group people, own rooms and limit roles ("manager of Logistics").

| Key | Required | Meaning |
| --- | --- | --- |
| `key` | ✓ | Short Latin id (`logistics`, `quality`). Used in `people.csv` and `rooms.yaml`; never change it once in use. |
| `name` | ✓ | Display name (translatable). |
| `color` | | Badge colour. |
| `notify_email` | | Optional shared mailbox (e.g. a Microsoft 365 group) for the department. |

## roles.yaml

The Hub has four built-in roles: **administrator** (everything), **manager**, **auditor** (reads, changes
nothing) and **employee**. Add your own:

```yaml
- key: people_viewer
  name: { el: "Πρόσβαση στον κατάλογο", en: "People directory viewer" }
  description: { en: "Can open the people directory." }
  color: "#0891B2"
  permissions: [users.view]
```

A role is created with the permissions listed here. Once it exists, administrators change its
permissions in **Admin → Roles**; installing the pack again only updates its name, description and colour,
so edits are never overwritten. The `admin` role cannot be redefined and no custom role can hold the
wildcard.

### Permissions

| Permission | Allows |
| --- | --- |
| `users.view` / `users.manage` | See the people directory / add, edit and deactivate people |
| `roles.manage` | Create roles and change what they may do |
| `departments.manage` | Manage departments |
| `apps.manage` | Manage the home page tiles |
| `settings.manage` | Company settings, branding, e-mail and the pack |
| `audit.view` | Read and export the audit trail |
| `directory.sync` | Run and approve the Microsoft 365 sync |
| `rooms.view` | See who booked a room and why (visitors only see busy or free) |
| `rooms.book` / `rooms.book_for_others` | Book rooms / book on behalf of someone else |
| `rooms.edit_any` | Change or cancel other people's bookings |
| `rooms.approve` | Approve bookings of rooms that need approval |
| `rooms.manage` | Manage areas, rooms and booking types |
| `rooms.export` | Export bookings to Excel |

A role can be given **for the whole company** or **for one department**. A department-scoped
`rooms.approve` lets a Logistics manager approve only the rooms Logistics owns.

## apps.yaml

The tiles on the home page, in this order.

| Key | Required | Meaning |
| --- | --- | --- |
| `key` | ✓ | Short id. For a native module tile it is the module's key (`rooms`). |
| `kind` | | `link` (default: opens another app, needs `url`), `soon` (a "coming soon" placeholder) or `native` (a module of the Hub). |
| `name` | ✓ | Translatable. |
| `description` | | Translatable one-liner under the name. |
| `icon` | | A [Boxicons](https://boxicons.com) name: `bx-calendar` is the outline, `bxs-truck` the solid one (both styles exist for many icons). Lucide names from earlier versions (`calendar-days`) are translated. An unknown name is reported when the pack is checked. |
| `color` | | Tile icon colour. Defaults to the accent. |
| `url` | for `link` | `http://`, `https://` or a path starting with `/`. |
| `open_in` | | `blank` (new tab, default) or `self`. |
| `visibility` | | `public` (visitors too), `auth` (any signed-in person, default) or `permission` (needs `permission`). |
| `permission` | for `permission` | A permission from the table above. |
| `enabled` | | `false` hides the tile. |

Visitors (not signed in) see only `public` tiles and are told that more apps appear after they sign in.
Every other app keeps its own sign-in: since all of them use the same Microsoft Entra tenant, the hop from
the Hub is normally silent.

## people.csv

On a new Hub the pack must name **at least one administrator** (a row with the role `admin`, not limited to a department); otherwise nobody could sign in and the pack is refused. Everybody else can come from Microsoft 365 and the approval queue.

```csv
name,email,roles,departments,job_title,password
Jane Doe,jane.doe@example.com,admin,it*,IT Manager,
Nikos Papas,nikos@example.com,employee;manager@logistics,logistics*;warehouse,Logistics Lead,
```

| Column | Meaning |
| --- | --- |
| `name` | Full name. |
| `email` | Work email. People sign in with Microsoft 365 using this address. |
| `roles` | Role keys separated by `;`. Limit a role to one department with `@`: `manager@logistics`. Empty means `employee`. (The old single `role` column is read as `roles`.) |
| `departments` | Department keys separated by `;`. A trailing `*` marks the department lead. |
| `job_title` | Optional. |
| `password` | Optional, only for local sign-in (`ENABLE_LOCAL_AUTH=true`), e.g. for a first administrator. Never put real passwords in a shared pack. Set only when the person has none yet. |

Installing again **adds** roles and departments to people but never removes any; manage removals in
**Admin → People**.

## rooms.yaml

Areas, rooms and booking types of the Meeting Rooms module. See [ROOMS.md](ROOMS.md).

## onboarding.yaml

Templates for new-starter checklists: one for everybody and one per department, each a list of steps with an owner (the new colleague, their
manager or a role), a day relative to the first day, and optionally an equipment category (done when the person holds one), a room (a button books it) or a link.
See [ONBOARDING.md](ONBOARDING.md).

## Modules and pack files

Modules can add their own pack file (like `rooms.yaml`). The loader validates it together with the rest, so
`--validate-only` reports every problem in one go. See [MODULE_GUIDE.md](MODULE_GUIDE.md).
