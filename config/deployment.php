<?php

return [
    'demo' => env('APP_DEMO_MODE', false),
    'canonical_https' => env('APP_CANONICAL_HTTPS', false),
    // Code donné par Google Search Console (méthode « Balise HTML »).
    'google_site_verification' => trim((string) env('GOOGLE_SITE_VERIFICATION', '')),
    'bootstrap_enabled' => env('PLATFORM_BOOTSTRAP_ENABLED', false),
    'setup_token' => env('PLATFORM_SETUP_TOKEN'),
    'ephemeral_files' => env('FILES_EPHEMERAL', false),
    'free_database' => env('DATABASE_FREE_PLAN', false),
    'bootstrap' => [
        'email' => env('PLATFORM_BOOTSTRAP_EMAIL'),
        'password' => env('PLATFORM_BOOTSTRAP_PASSWORD'),
        'totp_secret' => env('PLATFORM_BOOTSTRAP_TOTP_SECRET'),
    ],
    // Name of a header that the hosting edge overwrites on every request (Render: CF-Connecting-IP).
    // Leave empty elsewhere: a visitor could then choose the address used by the rate limits.
    'client_ip_header' => trim((string) env('CLIENT_IP_HEADER', '')),
    // Enable only behind a proxy that replaces incoming forwarded headers.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),
];
