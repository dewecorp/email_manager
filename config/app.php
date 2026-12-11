<?php

declare(strict_types=1);

return [
    'name' => (string) env('APP_NAME', 'Email Manager'),
    'version' => '0.2.0',
    'env' => (string) env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOL),
    'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/'),
    'base_path' => trim((string) parse_url((string) env('APP_URL', ''), PHP_URL_PATH), '/'),
    'timezone' => (string) env('APP_TIMEZONE', 'Asia/Jakarta'),
    'key' => (string) env('APP_KEY', ''),
];
