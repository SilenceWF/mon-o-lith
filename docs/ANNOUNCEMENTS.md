# Announcements

A short notice that appears as a **banner under the header, on every page**, for everybody who is signed in or for some departments, for
a while: "the office is closed on Friday", "VPN maintenance tonight", "fire drill at 11:00". It is for things people must notice,
not for long content (use a company [board](BOARDS.md) for that).

## Writing one (permission `announcements.manage`)

**Administration → Announcements → New announcement.**

| Field | Meaning |
| --- | --- |
| Headline, more detail | In each language of the company (leave one empty and the first filled one is shown). Detail is a sentence or two. |
| How important | *Information* (blue), *Warning* (amber), *Urgent* (red, read out first by screen readers). The most urgent is shown first. |
| Who sees it | Everybody, or chosen departments. People who are not signed in never see a notice. |
| Shows from / until | In the company's time. Empty start: from now. Empty end: until somebody ends it. |
| Link | An optional "Open" button: a page of the Hub (`/rooms`) or an `https://` address. Nothing else is accepted. |
| People can close it | On by default. A closed banner stays closed for that person. Switch it off for what everybody must see until it ends. |
| Also tell people by the bell and on their phones | Once, when it starts (within a minute): a notification in the bell, and on phones that switched notifications on. Use it for what cannot wait. |

*End now* stops a notice; *Delete* removes it. A notice shows at most three banners at a time ("2 more notices" says the rest are
waiting); new ones appear within a minute without reloading the page.

By default only administrators hold `announcements.manage`; give it to a role (for example "Communications") in **Administration → Roles**.

## What it keeps

Only the text, the dates and who closed which banner (so it stays closed for them). Closing a banner is stored for the person; it is part
of their downloadable data and goes when they are anonymised. A notice that ended more than the retention period ago (the one for
notifications, 90 days by default) is deleted by the nightly privacy job, with the list of who closed it. The audit trail records that a
notice was made, changed, ended or deleted, by number, never its text.

## Training and ISO 27001: the Hub holds nothing

Acknowledgements of policies and training results belong in the training system (edu-cate-ees) and nowhere else, so that there is one record
for the auditors. The Hub deliberately has **no** "I have read and understood" button and no per-person training status.

If you want the training system to be able to *alert* people in the Hub ("You have a training due: Security awareness, by 15 January"), this is
the smallest design, **not built yet**: one signed, token-protected call from the training system that posts a generic notice for one person
(by email address: a title, an optional link, an end date) and one call that clears it when the training is done. The Hub would keep only that
text until it is cleared or ends, never results or content, and the endpoint would stay off until an administrator creates a token for it.
The training system needs a small outgoing call for this; nothing in the Hub changes for people who do not use it.
