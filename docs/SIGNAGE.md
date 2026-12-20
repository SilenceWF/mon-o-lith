# Wall displays (digital signage)

A TV or tablet on the wall that turns through slides by itself and needs no sign-in: which rooms are free right now, how the
rest of the day looks, the company announcements, how many laptops and cars are free. Nothing to install on the TV: it only
needs a browser.

## Set one up

1. **Administration → Wall displays → New display.** Give it a name (e.g. "Reception"), tick the slides, choose how many
   seconds each stays (5 to 120).
2. Copy its link (or press **Open**) and open that link in the TV's browser. Press F11 for full screen. Leave it.

| Slide | Shows |
|---|---|
| Meeting rooms now | each room, free or busy and until when. With *Show meeting titles* on, the title of the running meeting, but only for rooms that allow titles on their display. |
| Today in the rooms | the rest of today for every room as a free/busy strip with a "now" line. Never titles or names. |
| Announcements | the company-wide boards (pinned first), as pictures, with their title and description. Personal and department boards are never shown. |
| Equipment | free of total for each kind: laptops, projectors, company cars. |
| Visitors | a welcome for today's visitors, by name and company only (never who they visit). See [VISITORS.md](VISITORS.md). |

A slide with nothing to show (no company board yet, no equipment) is skipped, not shown empty. A display can be limited to one
area of rooms ("Ground floor only") and set to Greek or English independent of the company's default.

## What it does by itself

* Updates its data every 30 seconds. The browser turns the slides, so a screen with many slides still makes one request every
  half minute.
* Keeps the screen awake (where the browser supports it), reloads itself every six hours to pick up a new version of the Hub,
  and recovers on its own after the network or server was away.
* Scales with the screen: the same page fills a laptop, a 1080p and a 4K TV.
* Looks like the rest of the Hub: the company's colours, logo, background and style.

## Security

The link is signed and carries a secret, so it cannot be guessed or edited. **Anyone who has the link can see the display**, so
treat it like a key to the lobby: hand it out only where it is needed. **Make a new link** (in the display's editor) stops
the old one at once, including on screens that are already open (they say so within 30 seconds). A display shows only what is
safe on a wall: free/busy, no names, no descriptions, titles only when the screen and the room both allow it, and
only the boards meant for the whole company. Switching a display off or deleting it also stops its link. Changes are recorded in
the audit trail.

## Notes

* Needs the Hub to be reachable from the TV's network. A TV on a guest network will not see an internal Hub.
* Some TVs' built-in browsers are old. A cheap stick (Chromecast with Google TV, Fire TV, a Raspberry Pi in kiosk mode) or an
  Android tablet works best. For a Raspberry Pi: `chromium --kiosk "<link>"`.
