<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'auto_provision' => env('GOOGLE_AUTO_PROVISION', false),
        'allowed_domains' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('GOOGLE_ALLOWED_DOMAINS', '')),
        ))),
    ],

    'keycloak' => [
        'base_url' => env('KEYCLOAK_BASE_URL'),
        'realm' => env('KEYCLOAK_REALM', 'master'),
        'client_id' => env('KEYCLOAK_CLIENT_ID'),
        'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),
        'redirect' => env('KEYCLOAK_REDIRECT_URI'),
        'auto_provision' => env('KEYCLOAK_AUTO_PROVISION', false),
        'allowed_domains' => array_values(array_filter(array_map('trim', explode(',', (string) env('KEYCLOAK_ALLOWED_DOMAINS', ''))))),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
     * Akun Super Admin dibuat oleh SuperAdminSeeder. Samakan nilai-nilai ini
     * dengan akun Super Admin Tracko agar akses lintas sistem konsisten.
     */
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    'tracko' => [
        'base_url' => env('TRACKO_API_URL'),
        'mcp_key' => env('TRACKO_MCP_API_KEY'),
        'frontend_url' => env('TRACKO_FRONTEND_URL'),
        'timeout' => (int) env('TRACKO_TIMEOUT', 15),
        'upload_timeout' => (int) env('TRACKO_UPLOAD_TIMEOUT', 120),
        'default_branch' => env('TRACKO_DEFAULT_BRANCH', 'dsi'),
    ],

];
