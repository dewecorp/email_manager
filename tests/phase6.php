<?php

declare(strict_types=1);

// File uji hanya untuk CLI; jangan pernah dieksekusi lewat browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$failures = 0;
$check = static function (bool $condition, string $name) use (&$failures): void {
    echo ($condition ? 'PASS' : 'FAIL') . "  {$name}\n";
    if (!$condition) {
        $failures++;
    }
};

$manifestPath = dirname(__DIR__) . '/public/manifest.json';
$swPath = dirname(__DIR__) . '/public/sw.js';
$tauriConfPath = dirname(__DIR__) . '/src-tauri/tauri.conf.json';
$cargoPath = dirname(__DIR__) . '/src-tauri/Cargo.toml';

$check(is_file($manifestPath), 'manifest.json PWA tersedia');
$check(is_file($swPath), 'Service Worker sw.js tersedia');
$check(is_file($tauriConfPath), 'Konfigurasi Tauri tauri.conf.json tersedia');
$check(is_file($cargoPath), 'Konfigurasi Rust Cargo.toml tersedia');

$manifest = json_decode((string) file_get_contents($manifestPath), true);
$check(is_array($manifest) && isset($manifest['name'], $manifest['start_url']), 'manifest.json valid');

$tauri = json_decode((string) file_get_contents($tauriConfPath), true);
$check(is_array($tauri) && isset($tauri['tauri'], $tauri['build']), 'tauri.conf.json valid');

echo "\n";
if ($failures === 0) {
    echo "Semua uji Fase 6 lulus.\n";
    exit(0);
}

echo "{$failures} uji gagal.\n";
exit(1);
