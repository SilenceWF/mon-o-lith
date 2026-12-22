# Connected apps: notices from the company's other apps

Another app can tell a person **in the Hub** that something waits for them **there**. The first one is the training system
([edu-cate-ees](https://github.com/SilenceWF/edu-cate-ees)): "Security awareness training is due, by 15 January".

The Hub keeps **only the notice**: who, a title, maybe a date and a link. It holds no results, answers or history, and it is deleted
as soon as the other app says so, or **14 days** after the app last confirmed it (so a switched-off app leaves nothing behind).
Training evidence and ISO 27001 records stay in the training system.

## Set it up (5 minutes)

Two addresses are involved, each set in its own `.env` as `APP_URL`: the **Hub's** (for example `https://hub.company.local`, typed into the other
app) and the **other app's** (for example `https://training.company.local`, where the notice's link leads).

1. **In the Hub:** *Administration → Settings → Connected apps*: give a name (`Training`) and press **Connect**. Copy the secret: it is
   shown once.
2. **In the other app** (edu-cate-ees: *Admin → Settings → Hub alerts*): type the Hub's address, the same short id (`training`) and the
   secret, switch it on, then **Test the connection** and **Send now**.

After that the training system sends the whole list every hour, and right away when somebody finishes a step.

## If the other app says the Hub refused the call

Look at the connection's card in *Connected apps* and press the test button in the other app again:

| The card says | Do this |
|---|---|
| the secret does not match | **New secret**, paste it in the other app, **save** there, test again |
| the connection is switched off | **Switch on** |
| the clocks are some minutes apart | set the time on both servers (NTP) |
| a call came with an id that is not connected here | use the same short id on both sides |
| nothing at all (still "Not heard from yet") | the other app's address points to a different Hub or copy of it |

The other app is told only that it was refused; the reason is shown to administrators here and kept for a week.

## What the person sees

* A notice under the header on every page: title, app, "due by …" (red once overdue) and a link. *Not today* closes it until tomorrow.
* It appears in **My day** under what needs you, in the bell (once, when it first appears) and on the phone if they like (*Notices from
  other apps* in [notification settings](NOTIFICATIONS.md)), and in the [daily email summary](NOTIFICATIONS.md#daily-email-summary).
* Nobody else sees it, and administrators cannot list who has what: the settings page shows counts only.

## The protocol

`POST /integrations/alerts` with a JSON body, and three headers:

| Header | Value |
|---|---|
| `X-Hub-App` | the connection's short id |
| `X-Hub-Timestamp` | the Unix time now (calls more than 5 minutes off are refused) |
| `X-Hub-Signature` | `sha256=` + HMAC-SHA256, hex, of `<timestamp>` + a newline + the raw body, with the secret |

```json
{
  "mode": "replace",
  "alerts": [
    { "email": "nina@company.com", "reference": "training-due",
      "title": { "en": "Security training is due", "el": "Εκκρεμεί εκπαίδευση" },
      "url": "https://training.company.local/", "due_on": "2027-01-15" }
  ]
}
```

* `mode: "replace"`: this is everything the app has now; whatever it does not list is over. `mode: "merge"`: add or change the listed
  ones and end the ones in `remove: [{ "email": "…", "reference": "…" }]`.
* A person is found by email address (active people only); addresses the Hub does not know are counted, not stored.
* `reference` is the app's own name for the notice (letters, digits, `. _ : -`, up to 80); `title` is a text or one per language
  (up to 160 characters); `url` is `http(s)`; `due_on` is `YYYY-MM-DD`; up to 5000 entries and 2 MB per call.
* Answers: `200` with counts (`received, matched, created, updated, removed, unknown`), `401` (wrong id, secret or clock, or the
  connection is switched off), `422` (what is wrong), `413`, `429` (more than 60 calls a minute).

No session and no cookie is involved. Use `https`: the signature protects the content from being changed, not from being read.

## Security

* The secret is stored encrypted (with the Hub's `APP_KEY`); **New secret** replaces it at once. Connecting, switching off, removing and
  changing the secret are written to the audit trail, and so is every change in the notices (counts, never names).
* A call can only touch its own app's notices.
