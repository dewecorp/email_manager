<?php

declare(strict_types=1);

/**
 * Setel ulang password pengguna (khusus CLI).
 *
 * Pemakaian:
 *   php bin/reset-password.php --email=admin@contoh.com --password=PasswordBaru123
 *   php bin/reset-password.php --email=admin@contoh.com
 *
 * Bila --password tidak diisi, password diminta lewat input (tidak tampil di history shell).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$options = getopt('', ['email:', 'password::']);

$email = strtolower(trim((string) ($options['email'] ?? '')));
if ($email === '' && !empty($argv[1]) && !str_starts_with((string) $argv[1], '--')) {
    $email = strtolower(trim((string) $argv[1]));
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Email tidak valid.\n");
    fwrite(STDERR, "Contoh: php bin/reset-password.php --email=admin@contoh.com --password=PasswordBaru123\n");
    exit(1);
}

$password = (string) ($options['password'] ?? '');

if ($password === '') {
    fwrite(STDOUT, 'Password baru (minimal 10 karakter): ');
    $input = fgets(STDIN);
    $password = is_string($input) ? trim($input) : '';
}

if (mb_strlen($password) < 10) {
    fwrite(STDERR, "Password minimal 10 karakter.\n");
    exit(1);
}

$pdo = Database::connection();

$stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if ($row === false) {
    fwrite(STDERR, "Pengguna dengan email {$email} tidak ditemukan.\n");
    fwrite(STDERR, "Daftar email tersedia:\n");
    foreach ($pdo->query('SELECT email FROM users ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN) as $row) {
        fwrite(STDERR, '  - ' . $row . "\n");
    }
    exit(1);
}

$pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
    ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $row['id']]);

// Sesi lama dicabut supaya password baru wajib dipakai.
$pdo->prepare('UPDATE user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL')
    ->execute([date('Y-m-d H:i:s'), (int) $row['id']]);

$previous = (string) $row['password_hash'];
$previousKind = str_starts_with($previous, '$argon2id$')
    ? 'argon2id'
    : (str_starts_with($previous, '$argon2i$') ? 'argon2i' : (str_starts_with($previous, '$2y$') ? 'bcrypt' : 'tidak dikenal'));

echo "Password diperbarui untuk {$email}.\n";
echo "Hash lama: {$previousKind}.\n";
echo "Algoritma baru: bcrypt (PASSWORD_DEFAULT), tersedia di semua PHP 8.x.\n";
echo "Semua sesi pengguna ini sudah diakhiri. Silakan login kembali.\n";
