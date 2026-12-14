<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$email = strtolower(trim((string) env('ADMIN_EMAIL', '')));
$password = (string) env('ADMIN_PASSWORD', '');
$name = trim((string) env('ADMIN_NAME', 'Administrator'));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "ADMIN_EMAIL tidak valid. Isi di .env terlebih dahulu.\n");
    exit(1);
}

if (strlen($password) < 10) {
    fwrite(STDERR, "ADMIN_PASSWORD minimal 10 karakter. Isi di .env terlebih dahulu.\n");
    exit(1);
}

$pdo = Database::connection();

$options = getopt('', ['reset-password']);
$resetPassword = isset($options['reset-password']);

$stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$existing = $stmt->fetchColumn();

if ($existing === false) {
    // Jangan buat owner kedua bila email di .env sudah diubah tetapi owner
    // lama masih ada di database.
    $ownerId = $pdo->query("SELECT id FROM users WHERE role = 'owner' ORDER BY id ASC LIMIT 1")->fetchColumn();

    if ($ownerId !== false) {
        $userId = (int) $ownerId;
        echo "Owner sudah ada di database dengan email lain; user baru tidak dibuat.\n";
        echo "Email di .env (ADMIN_EMAIL) hanya dipakai saat owner pertama kali dibuat.\n";
    } else {
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)')
            ->execute([$name !== '' ? $name : 'Administrator', $email, password_hash($password, PASSWORD_DEFAULT), 'owner']);
        $userId = (int) $pdo->lastInsertId();
        echo "User owner dibuat: {$email}\n";
    }
} else {
    $userId = (int) $existing;
    echo "User sudah ada: {$email}\n";
}

if ($resetPassword) {
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
    $pdo->prepare('UPDATE user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL')
        ->execute([date('Y-m-d H:i:s'), $userId]);
    echo "Password disetel ulang dari ADMIN_PASSWORD (.env); semua sesi dicabut.\n";
}

$categories = [
    ['Pribadi', 'pribadi', '#0ea5e9', 1],
    ['Pekerjaan', 'pekerjaan', '#6366f1', 2],
    ['Madrasah', 'madrasah', '#10b981', 3],
    ['Administrasi', 'administrasi', '#f59e0b', 4],
    ['Cadangan', 'cadangan', '#64748b', 5],
];

$insertCategory = $pdo->prepare(
    'INSERT INTO account_categories (user_id, name, slug, color, is_system, sort_order)
     VALUES (?, ?, ?, ?, 1, ?)
     ON DUPLICATE KEY UPDATE name = VALUES(name), color = VALUES(color), sort_order = VALUES(sort_order)'
);

foreach ($categories as [$categoryName, $slug, $color, $sort]) {
    $insertCategory->execute([$userId, $categoryName, $slug, $color, $sort]);
}

$defaults = [
    'theme' => 'light',
    'language' => 'id',
    'sync_interval_minutes' => 5,
    'notify_new_mail' => true,
    'per_page' => 50,
    'backup_include_credentials' => true,
    'session_idle_minutes' => (int) config('security.session.lifetime', 120),
];

$insertSetting = $pdo->prepare(
    'INSERT INTO application_settings (user_id, setting_key, setting_value)
     VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE setting_value = setting_value'
);

foreach ($defaults as $key => $value) {
    $insertSetting->execute([$userId, $key, json_encode($value, JSON_UNESCAPED_UNICODE)]);
}

echo "Kategori sistem dan pengaturan default siap.\n";
