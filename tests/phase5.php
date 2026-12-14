<?php

declare(strict_types=1);

// File uji hanya untuk CLI; jangan pernah dieksekusi lewat browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Security\BackupCipher;
use App\Services\Backup\BackupService;

$failures = 0;
$check = static function (bool $condition, string $name) use (&$failures): void {
    echo ($condition ? 'PASS' : 'FAIL') . "  {$name}\n";
    if (!$condition) {
        $failures++;
    }
};

$password = 'RahasiaBackup2026!';
$plain = json_encode(['app' => 'Email Manager', 'test' => true]);

$encrypted = BackupCipher::encrypt($plain, $password);
$check(isset($encrypted['ciphertext'], $encrypted['salt'], $encrypted['nonce'], $encrypted['tag']), 'BackupCipher mengenkripsi dengan Argon2id + AES-256-GCM');

$decrypted = BackupCipher::decrypt($encrypted['ciphertext'], $password, $encrypted['salt'], $encrypted['nonce'], $encrypted['tag']);
$check($decrypted === $plain, 'BackupCipher mendekripsi dengan benar');

$failed = false;
try {
    BackupCipher::decrypt($encrypted['ciphertext'], 'password-salah', $encrypted['salt'], $encrypted['nonce'], $encrypted['tag']);
} catch (Throwable) {
    $failed = true;
}
$check($failed, 'Dekripsi dengan password salah ditolak');

$pdo = Database::connection();
$pdo->beginTransaction();

try {
    $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)')
        ->execute(['Backup User', 'backup.user@example.test', password_hash('x', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO google_accounts (user_id, google_sub, email, display_name, connection_status) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, 'backup-sub-1', 'backup.acc@example.test', 'Akun Backup', 'connected']);

    $result = BackupService::create($userId, $password, true);
    $check(is_file($result['path']) && $result['size'] > 0, 'BackupService menghasilkan file ZIP `.emgm.zip`');

    $restoreResult = BackupService::restore($userId, $result['path'], $password);
    $check($restoreResult['accounts'] === 1, 'BackupService memulihkan akun dengan sukses');

    @unlink($result['path']);
} finally {
    $pdo->rollBack();
}

echo "\n";
if ($failures === 0) {
    echo "Semua uji Fase 5 lulus.\n";
    exit(0);
}

echo "{$failures} uji gagal.\n";
exit(1);
