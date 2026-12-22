<?php

declare(strict_types=1);

// The web app is the only browser origin, and normally it is same-origin through Nginx.
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
    'allowed_origins' => [rtrim((string) env('FRONTEND_URL', 'http://localhost:5180'), '/')],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Accept-Language', 'Authorization', 'Content-Type', 'X-Client', 'X-Request-Id'],
    'exposed_headers' => ['X-Request-Id', 'X-Support-Grant', 'Retry-After'],
    'max_age' => 3600,
    'supports_credentials' => true,
];
