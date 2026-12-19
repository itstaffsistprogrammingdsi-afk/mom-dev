<?php

return [
    'apk_url' => env('MOBILE_APK_URL'),
    'apk_path' => env('MOBILE_APK_PATH'),
    'apk_directory' => storage_path('app/builds'),

    'push' => [
        'driver' => env('PUSH_DRIVER', 'null'),
        'firebase' => [
            'project_id' => env('FIREBASE_PROJECT_ID'),
            'client_email' => env('FIREBASE_CLIENT_EMAIL'),
            'private_key' => env('FIREBASE_PRIVATE_KEY'),
            'credentials_path' => env('FIREBASE_CREDENTIALS_PATH'),
        ],
    ],
];
