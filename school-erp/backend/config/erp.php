<?php

declare(strict_types=1);

return [
    // Where the single-page app lives: used for links in emails and as the only CORS origin.
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5180'), '/'),

    'token_ttl_minutes' => (int) env('TOKEN_TTL_MINUTES', 720),

    // Keep true everywhere except plain-http setups on a non-localhost address.
    'secure_cookies' => (bool) env('SECURE_COOKIES', true),

    // Failed attempts only, so a whole staff room behind one IP is not locked out by logging in.
    'login' => [
        'max_failures_per_account' => 5,
        'account_lock_seconds' => 900,
        'max_failures_per_ip' => (int) env('LOGIN_MAX_FAILURES_PER_IP', 5),
        'ip_lock_seconds' => 60,
    ],

    // School days, cut-offs and displayed times follow this; timestamps are stored in UTC (ADR-010).
    'timezone' => 'Asia/Kolkata',

    // Every sign-in, reset and invitation request from one address. A whole school often shares one.
    'auth_requests_per_minute' => (int) env('AUTH_REQUESTS_PER_MINUTE', 60),

    'support_grant_max_minutes' => 1440,

    // Upper bound of any list page (API_DOCUMENTATION §6).
    'max_per_page' => 100,
];
