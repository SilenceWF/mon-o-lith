<?php

return [
    'installed' => 'Pack installed: :departments departments, :roles roles, :apps app tiles, :people_created new people, :people_updated updated.',
    'errors' => [
        'too_big' => 'The pack is too large: it may hold at most 500 files and 50 MB when unpacked.',
        'bad_zip' => 'The file is not a valid .zip.',
        'not_found' => 'Folder :path was not found.',
        'no_manifest' => 'No pack.yaml was found in the pack.',
    ],
    'setup' => [
        'bad_token' => 'The setup code is wrong.',
        'token' => 'Setup code',
        'token_hint' => 'Find it in storage/app/setup-token on the server, or run: php artisan setup:token',
        'title' => 'First-time setup',
        'lead' => 'The Hub needs a "company pack": a folder with your company\'s logo, colours, backgrounds, departments, roles, app tiles, rooms and people.',
        'upload_title' => 'Upload your company pack',
        'upload_lead' => 'Zip the pack folder into a .zip file (see docs/PACK_GUIDE.md).',
        'upload' => 'Install pack',
        'demo_title' => 'Or try the demo',
        'demo_lead' => 'A fictional company with departments, rooms and test accounts, so you can see how it works.',
        'demo' => 'Install demo',
        'cli' => 'Or from the command line:',
    ],
];
