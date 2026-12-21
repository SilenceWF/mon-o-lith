<?php

return [
    'users' => ['view' => 'See the people directory', 'manage' => 'Add, edit and deactivate people'],
    'roles' => ['manage' => 'Manage roles and their permissions'],
    'departments' => ['manage' => 'Manage departments'],
    'apps' => ['manage' => 'Manage the launcher tiles'],
    'settings' => ['manage' => 'Change company settings, branding and the pack'],
    'audit' => ['view' => 'Read the audit trail'],
    'announcements' => ['manage' => 'Write announcements (the banner under the header)'],
    'directory' => ['sync' => 'Run and approve the Microsoft 365 sync', 'browse' => 'Find colleagues: name, job title, department and work email'],
    'rooms' => [
        'view' => 'See meeting titles and details',
        'book' => 'Book rooms',
        'book_for_others' => 'Book rooms for other people',
        'edit_any' => "Change and cancel anyone's bookings",
        'approve' => 'Approve or reject booking requests',
        'manage' => 'Manage rooms, areas and booking types',
        'export' => 'Export bookings to Excel',
    ],
    'planner' => ['use' => 'Use the personal planner (to-dos and reminders)'],
    'assets' => [
        'view' => 'See equipment and vehicles and who has them',
        'use' => 'Take and return equipment and vehicles',
        'record_for_others' => 'Record taking and returning for other people',
        'history' => 'Read the history of who took what',
        'manage' => 'Manage the equipment and vehicles catalogue',
    ],
    'boards' => [
        'view' => 'Open boards shared with them, their departments and everyone',
        'create' => 'Start personal and department boards',
        'publish' => 'Start and run boards for the whole company (announcements)',
        'manage' => "Run any department or company board, whoever started it (never somebody's personal board)",
    ],
    'visitors' => ['use' => 'Announce visitors and see the ones they expect', 'frontdesk' => 'Run the front desk: see every visitor, check people in and out, announce visitors for anyone'],
    'onboarding' => ['use' => 'See and tick the new-starter steps that are yours, and your own first-days checklist', 'manage' => 'Run new-starter checklists: write the templates, start a checklist for anybody, see them all'],
    'presence' => ['use' => 'Say where you work each day (office, remote, away) and see what colleagues said'],
    'groups' => ['onboarding' => 'New starters', 'presence' => 'Where I work', 'hub' => 'Hub', 'rooms' => 'Meeting rooms', 'planner' => 'Planner', 'assets' => 'Equipment and vehicles', 'boards' => 'Boards', 'visitors' => 'Visitors'],
];
