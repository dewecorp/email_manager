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
        // Scope penuh diperlukan untuk hapus permanen (users.messages.delete).
        // gmail.modify hanya bisa memindahkan email ke Sampah.
        'https://mail.google.com/',
        'https://www.googleapis.com/auth/gmail.modify',
        'https://www.googleapis.com/auth/gmail.send',
        // Drive manager: akses penuh semua file Drive akun ini.
        'https://www.googleapis.com/auth/drive',
    ],
];
