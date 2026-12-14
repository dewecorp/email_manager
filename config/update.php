<?php

declare(strict_types=1);

return [
    // Sumber pembaruan aplikasi (tarik dari remote).
    'repository' => (string) env('UPDATE_REPOSITORY', 'https://github.com/dewecorp/email_manager.git'),
    'branch' => (string) env('UPDATE_BRANCH', 'master'),

    // Kosongkan untuk diturunkan otomatis dari repository + branch.
    'archive_url' => (string) env('UPDATE_ARCHIVE_URL', ''),

    // Batas waktu unduh/perintah git (detik).
    'timeout' => (int) env('UPDATE_TIMEOUT', 180),

    // Jalankan migrasi database otomatis setelah update.
    // Default false: data & skema database tidak pernah disentuh oleh fitur update.
    'run_migrations' => filter_var(env('UPDATE_RUN_MIGRATIONS', false), FILTER_VALIDATE_BOOL),

    // Path yang tidak boleh ditimpa saat pembaruan.
    'protected' => [
        '.git',
        '.env',
        '.env.local',
        '.env.production',
        'vendor',
        'node_modules',
        'storage',
        'public/uploads',
        // Folder uji tidak boleh ikut terpasang di server produksi.
        'tests',
    ],
];
