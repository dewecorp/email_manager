<?php

declare(strict_types=1);

return [
    'session' => [
        'name' => (string) env('SESSION_NAME', 'em_session'),
        'lifetime' => (int) env('SESSION_LIFETIME', 120),
        'absolute' => (int) env('SESSION_ABSOLUTE', 20160),
        'secure' => filter_var(env('SESSION_SECURE', false), FILTER_VALIDATE_BOOL),
    ],
    'csrf' => [
        'header' => 'X-CSRF-Token',
    ],
];
