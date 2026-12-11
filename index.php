<?php

declare(strict_types=1);

/**
 * Front controller cadangan untuk hosting dengan document root di root proyek
 * (bukan di folder public/). Contoh: file diunggah ke public_html lalu domain
 * diarahkan ke public_html.
 *
 * Rekomendasi tetap: arahkan Document Root domain ke folder public/.
 * File ini membuat domain tetap normal walau Document Root belum bisa diubah.
 */

$public = __DIR__ . '/public';

if (!is_file($public . '/index.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Folder public/ tidak ditemukan. Unggah seluruh isi proyek, bukan hanya sebagian.';
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . ltrim(rawurldecode($path), '/');

// Sajikan aset statis publik langsung, walau mod_rewrite tidak aktif.
if (preg_match('#^/(assets|uploads|manifest\.json|sw\.js)(/|$)#', $path) === 1) {
    $relative = ltrim($path, '/');
    $file = $public . '/' . $relative;

    if (str_contains($relative, '..') || !is_file($file)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'File tidak ditemukan.';
        exit;
    }

    if (str_ends_with(strtolower($file), '.php')) {
        http_response_code(403);
        exit;
    }

    $types = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
    ];

    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($types[$extension] ?? 'application/octet-stream'));
    header('Content-Length: ' . (string) filesize($file));
    header('Cache-Control: public, max-age=86400');
    readfile($file);
    exit;
}

require $public . '/index.php';
