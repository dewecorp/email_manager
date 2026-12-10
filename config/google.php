<?php

declare(strict_types=1);

return [
    'client_id' => (string) env('GOOGLE_CLIENT_ID', ''),
    'client_secret' => (string) env('GOOGLE_CLIENT_SECRET', ''),
    'redirect_uri' => (string) (env('GOOGLE_REDIRECT_URI') ?: (env('APP_URL') ? rtrim((string) env('APP_URL'), '/') . '/oauth/google/callback' : '')),
    'scopes' => [
        'openid',
        'email',
        'profile',
        'https://www.googleapis.com/auth/gmail.modify',
        'https://www.googleapis.com/auth/gmail.send',
    ],
];
