# New-starter checklists

What a new colleague needs on their first days (the contract, a laptop, a welcome meeting, the induction course), who does each thing, and by when.
It is the mirror of the **leaver checklist** in *Administration → Privacy and data*: that one shows what a leaver still holds, this one makes sure
nothing is forgotten when somebody joins.

## How it works

1. **Templates** say what is needed. There is one for **everybody** and, if you like, one **per department**. Each is a list of steps.
2. **Starting a checklist** for a person (*New starters → Start a checklist*: who, first day, their manager) copies the templates that apply to them:
   the one for everybody and the ones for their departments. The result is a copy: changing a template later never changes a checklist under way.
3. Every step has an **owner**, a **due day** and, if needed, a link to **equipment** or a **room**. People tick their steps; the checklist is finished
   when every step is done.
4. Everybody who has steps is **told once** (bell, and phone if they like: see [NOTIFICATIONS.md](NOTIFICATIONS.md)): "Maria starts on 4 January: 3 steps are for you."
   What waits for you is on the **New starters** page and on the home page.

## Steps

| Field | Meaning |
|---|---|
| **Title**, **detail** | In every language of the Hub. |
| **Who does it** | **The new colleague** (they see it on their own checklist), **their manager** (chosen when the checklist starts), or **a role** such as HR or IT: everybody who holds that role sees it and may tick it. |
| **Day** | Days from the first day: `0` is the first day, `-3` three days before, `5` a week in. The step is overdue when its day has passed. |
| **Equipment** | Pick a kind (laptops, company cars…). The step is **done by itself** once the person holds an item of that kind in [Equipment](EQUIPMENT.md), however it was recorded. |
| **Room** | Pick a room, a time and a length. The step shows a **Book** button for that day; it books the room in the name of the person who presses it, and the step is done while that booking exists (open again if it is cancelled). Without a room, the step links to the room calendar of that day. |
| **Link** | An https link, for example the induction course in your training system. |

Anybody who may tick a step can also tick it by hand when it was done another way (the laptop was handed over before the checklist started).

## Who may do what

| Permission | What it allows | By default |
|---|---|---|
| `onboarding.use` | See the checklists that concern you (your own, the ones where you are the manager, the ones with a step for a role you hold) and tick your steps. | employee, manager, auditor |
| `onboarding.manage` | Write the templates (*Administration → New starters*), start and delete checklists, see all of them, tick any step. | administrators; the demo pack has an **HR** role |

Nobody else sees a new starter's checklist. A colleague with no step in it cannot open it.

## In the company pack

`onboarding.yaml` (see [PACK_GUIDE.md](PACK_GUIDE.md), and `packs/demo/onboarding.yaml`). Templates are matched by `key` and replaced as a whole when the pack is installed again;
templates written on the administration page (no key) are never touched. Equipment categories and rooms are named by their keys from `assets.yaml` and `rooms.yaml`.

```yaml
templates:
  - key: warehouse
    name: { en: "New in the warehouse" }
    department: warehouse
    steps:
      - title: { en: "Safety walk-through" }
        owner: manager
        day: 0
      - title: { en: "Hand over protective equipment" }
        owner: role:hr
        day: 0
```

## What it is not

* **Not a training or policy record.** Reading policies, the induction course, anything that has to be provable for an audit belongs in your training system. A step can **link** to it; the Hub does not
  record that somebody completed it there.
* **Not an assessment.** It lists what was done and by whom so that nothing is forgotten, not how well anyone is doing.

## Personal data

A checklist holds the person's name (through their account), their first day, their manager and what was ticked, by whom and when. It is **deleted 180 days after it was finished**, or 180 days after the first day
if it never was (set the period in *Administration → Privacy and data*, 30–730 days; the nightly `privacy:prune` does it). It is in the privacy notice, in the person's **My data** download (their own checklist), and deleted when the
person is anonymised. Starting, finishing and deleting a checklist and changing a template are recorded in the audit trail by number only.

## For developers

`App\Services\Onboarding\Onboardings` (start, tick, isDone, bookRoom, waiting, purge), models `Onboarding`, `OnboardingItem`, `OnboardingTemplate`, `OnboardingStep`, module `App\Modules\Onboarding\OnboardingModule`
and its pack section `OnboardingPackSection`.
