# The Hub on phones: install it, get notifications

There is **no Android or iOS app to build or publish.** The Hub is a web app that can be *installed*: it gets its own icon on
the home screen, opens full screen without the browser's address bar, and can show notifications. Everyone uses the same
code; nothing goes through an app store.

## For people

Open the menu under your name (top right). In **This device** you will see what your phone or computer can do:

| | Where | How |
|---|---|---|
| Install as an app | Android (Chrome), Windows/Mac/Linux (Chrome, Edge) | "Install as an app" |
| Install as an app | iPhone / iPad (Safari) | Share → **Add to Home Screen** |
| Notifications on this device | Android, desktop | the switch, then "Allow" |
| Notifications on this device | iPhone / iPad | **only after** it was added to the Home Screen (iOS 16.4 or newer) |

What arrives is exactly what lands in the bell: reminders that came due, overdue equipment and so on. Tapping it opens
the right page. Turn it off in the same place, per device. "Send a test" proves the whole way works.

### Buttons on a reminder

A reminder's notification has two buttons, **Snooze 1 h** and **Done**, that work without opening the Hub: Snooze moves the reminder
an hour on (it will notify again), Done removes it. A small confirmation ("Snoozed until 11:30.") shows for a moment. Repeating
reminders have no buttons. Android and desktop browsers (Chrome, Edge) show the buttons; **iPhone and iPad do not** (Safari
ignores notification buttons): tapping the notification opens the Hub as before.

How it stays safe: each button carries its own signed, single-use link inside the encrypted push message, so only the device that
got the message has it. The link names one person and one reminder, expires after 36 hours, and does nothing else; changing any
part of it makes it invalid, and pressing it twice does nothing the second time. It needs no sign-in (a notification button has
no session to use).

## For administrators

Which notices arrive on the phone, and when it may buzz, is each person's own choice: [NOTIFICATIONS.md](NOTIFICATIONS.md).

Notifications need two things:

1. **HTTPS.** Browsers only allow notifications on secure sites (and `localhost`). Set `APP_URL=https://…` and put the Hub
   behind TLS. On plain `http://` the Hub still installs as a shortcut, but the notification switch is not shown.
2. **Outbound access to the browsers' push services.** The Hub's *server* sends each notification to the push service of the
   person's browser (Google for Chrome/Android, Apple for Safari, Mozilla for Firefox, Microsoft for Edge). On a locked-down
   network allow outbound HTTPS to `fcm.googleapis.com`, `*.push.apple.com`, `*.push.services.mozilla.com` and
   `*.notify.windows.com`. Without it nothing breaks: the bell inside the Hub keeps working, only the "even when the Hub is
   closed" part does not. Messages are end-to-end encrypted; the push services cannot read them.

The Hub makes its own signing keys (VAPID) the first time they are needed and keeps them in the database, the private half
encrypted with `APP_KEY`. Moving the Hub to another server with its database needs nothing else. (Changing `APP_KEY` makes it
generate new keys; people then switch the notifications on again.)

| Setting (`.env`) | Meaning |
|---|---|
| `PUSH_ENABLED` | `true` by default. `false` hides the switch and sends nothing. |
| `PUSH_VAPID_PUBLIC`, `PUSH_VAPID_PRIVATE` | Your own keys instead of the generated ones (`php artisan tinker` → `Minishlink\WebPush\VAPID::createVapidKeys()`). |
| `PUSH_HOSTS` | Comma-separated domain suffixes a device may register. The default list is the four browser vendors. A device that registers anything else is refused, so the Hub cannot be tricked into calling internal addresses. |

Devices that stopped existing (uninstalled, cleared data) are forgotten automatically the first time the push service says so.
Each person keeps at most 10 devices.

## What is installed

* `/manifest.webmanifest`: name and colours come from the company pack (`branding`); the icon is drawn from the company's
  accent colour, or from the company's own square PNG favicon (at least 96 px) when one was uploaded. No design tool needed.
* `/sw.js`: the service worker. It caches only the small "no connection" page. Everything else is always loaded fresh, so
  nobody ever sees stale data or a stale sign-in.
* `/push/subscribe`, `/push/unsubscribe`, `/push/test`: signed-in only, rate limited.

## For module authors

Anything sent with Laravel's `database` notification channel is pushed automatically when it has a `title` (plus optional
`body` and `url`, which must be a page of the Hub). Nothing else to do; see `app/Listeners/PushNotification.php`.
To push directly: `app(\App\Services\Push\Push::class)->send($user, ['title' => '…', 'body' => '…', 'url' => '/rooms'])`.
A notification can ask for up to two buttons with a `toPush()` method returning `['actions' => [['action' => 'snooze', 'title' => '…', 'url' => '<signed relative link>']]]`
(see `App\Notifications\ReminderDue` and `PushController::act`). Links must be paths on this Hub.
