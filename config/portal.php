<?php

use App\Modules\Assets\AssetsModule;
use App\Modules\Boards\BoardsModule;
use App\Modules\Core\CoreModule;
use App\Modules\Onboarding\OnboardingModule;
use App\Modules\Planner\PlannerModule;
use App\Modules\Presence\PresenceModule;
use App\Modules\Rooms\RoomsModule;
use App\Modules\Visitors\VisitorsModule;

return [
    // Modules that plug into the Hub (permissions, pack sections, launcher tiles). See docs/MODULE_GUIDE.md.
    'modules' => [
        CoreModule::class,
        RoomsModule::class,
        PlannerModule::class,
        AssetsModule::class,
        BoardsModule::class,
        VisitorsModule::class,
        PresenceModule::class,
        OnboardingModule::class,
    ],

    // Code that unlocks the first-run setup screen. Leave empty to have the Hub create one in storage/app/setup-token.
    'setup_token' => env('SETUP_TOKEN'),

    // Email + password login. Meant for first setup and testing; production normally uses Microsoft SSO.
    'local_auth' => (bool) env('ENABLE_LOCAL_AUTH', false),

    // A Hub anybody on the internet may try: every visitor gets a copy of the fictional company, to do with as they like.
    // The database this Hub is configured with is never opened. Never on a real company's Hub. See docs/PUBLIC_DEMO.md.
    'demo' => [
        'public' => (bool) env('HUB_DEMO_PUBLIC', false),
        'dir' => env('HUB_DEMO_DIR') ?: storage_path('demo'),
        'locale' => env('DEMO_LOCALE', 'en'),
        'minutes' => (int) env('HUB_DEMO_MINUTES', 120),    // a copy nobody has used for this long is deleted
        'max' => (int) env('HUB_DEMO_MAX', 200),            // copies at the same time, about 1 MB each
        'per_hour' => (int) env('HUB_DEMO_PER_HOUR', 20),   // new copies for one address
    ],

    // How open pages learn about changes made by other people:
    //   poll    - the browser asks again every few seconds while the tab is visible (no extra process needed).
    //   reverb  - Laravel Reverb pushes changes (needs the reverb process: `php artisan reverb:start`, or the
    //             compose profile "live"); polling stays as a slow safety net. See docs/LIVE_UPDATES.md.
    'live' => [
        'mode' => env('HUB_LIVE', 'poll'),
        'poll_seconds' => (int) env('HUB_POLL_SECONDS', 20),
        // Where the browser reaches Reverb. Empty = the address the page came from (the web server proxies /app).
        'client' => [
            'host' => env('REVERB_CLIENT_HOST'),
            'port' => env('REVERB_CLIENT_PORT'),
            'scheme' => env('REVERB_CLIENT_SCHEME'),
        ],
    ],

    // Visitors' names, companies and plates are personal data: records older than this many days are deleted every night (at least 7).
    // Backups (php artisan hub:backup): one zip with the database, the uploaded files and the company pack. See docs/BACKUP.md.
    'backup' => [
        'enabled' => (bool) env('BACKUP_ENABLED', false),        // the nightly job; the command always works
        'dir' => env('BACKUP_DIR') ?: storage_path('app/backups'),
        'copy_to' => env('BACKUP_COPY_TO'),                      // a second folder (a network share, another disk) each backup is copied to
        'password' => env('BACKUP_PASSWORD'),                    // encrypts the archive (AES-256); strongly recommended: it holds personal data
        'keep' => (int) env('BACKUP_KEEP', 14),                  // how many backups to keep
        'stale_days' => 3,                                        // hub:doctor and Health warn when the newest is older
    ],

    'visitors' => [
        'retention_days' => (int) env('VISITORS_RETENTION_DAYS', 90),
        // How many invitation emails one person can send per day (so the Hub cannot be used to mail strangers in bulk).
        'invites_per_day' => (int) env('VISITORS_INVITES_PER_DAY', 30),
    ],

    // How much of a person's IP address the audit trail keeps (it cannot be edited afterwards, so this is decided when writing):
    // shorten (default: 203.0.113.0), full, or none.
    'audit' => [
        'ip' => env('AUDIT_IP', 'shorten'),
    ],

    // A monitoring address for IT: GET /health with `Authorization: Bearer <token>` (or ?token=) answers 200 when the Hub and its
    // scheduler are in order and 503 when not. Switched off (404) until a token is set.
    'health' => [
        'token' => env('HEALTH_TOKEN'),
    ],

    // Notifications on phones and desktops (Web Push). Needs HTTPS and the browsers' own push services (Google, Apple, Mozilla,
    // Microsoft) to be reachable from the server; without them the bell still works. The hosts listed are the only addresses
    // a device may register: add your own only if you run a push gateway.
    'push' => [
        'enabled' => (bool) env('PUSH_ENABLED', true),
        'vapid_public' => env('PUSH_VAPID_PUBLIC'),
        'vapid_private' => env('PUSH_VAPID_PRIVATE'),
        'hosts' => array_filter(array_map('trim', explode(',', (string) env('PUSH_HOSTS', 'googleapis.com,push.apple.com,push.services.mozilla.com,notify.windows.com,push.microsoft.com,google.com')))),
    ],

    // Boards: how often an open board asks for other people's changes (seconds; it asks faster while somebody else is there).
    'boards' => [
        'poll_seconds' => (int) env('BOARDS_POLL_SECONDS', 3),
    ],

    // Personal background images uploaded by people (stored privately, re-encoded to WebP).
    'backgrounds' => [
        'max_kb' => (int) env('BACKGROUND_MAX_KB', 2048),
        'max_edge' => 1920,
    ],
];
