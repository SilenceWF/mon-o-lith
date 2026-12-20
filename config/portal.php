<?php

use App\Modules\Assets\AssetsModule;
use App\Modules\Boards\BoardsModule;
use App\Modules\Core\CoreModule;
use App\Modules\Planner\PlannerModule;
use App\Modules\Rooms\RoomsModule;

return [
    // Modules that plug into the Hub (permissions, pack sections, launcher tiles). See docs/MODULE_GUIDE.md.
    'modules' => [
        CoreModule::class,
        RoomsModule::class,
        PlannerModule::class,
        AssetsModule::class,
        BoardsModule::class,
    ],

    // Code that unlocks the first-run setup screen. Leave empty to have the Hub create one in storage/app/setup-token.
    'setup_token' => env('SETUP_TOKEN'),

    // Email + password login. Meant for first setup and testing; production normally uses Microsoft SSO.
    'local_auth' => (bool) env('ENABLE_LOCAL_AUTH', false),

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
