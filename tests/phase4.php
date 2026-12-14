<?php

declare(strict_types=1);

// File uji hanya untuk CLI; jangan pernah dieksekusi lewat browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\Gmail\NotificationService;
use App\Services\Gmail\SearchBuilder;

$failures = 0;
$check = static function (bool $condition, string $name) use (&$failures): void {
    echo ($condition ? 'PASS' : 'FAIL') . "  {$name}\n";
    if (!$condition) {
        $failures++;
    }
};

$q1 = SearchBuilder::build(['q' => 'invoice', 'from' => 'boss@example.com', 'has_attachment' => true]);
$check($q1 === 'invoice from:boss@example.com has:attachment', 'SearchBuilder menghasilkan query Gmail');

$q2 = SearchBuilder::build(['subject' => 'rapat penting', 'after' => '2026-01-01', 'is_unread' => true]);
$check($q2 === 'subject:"rapat penting" after:2026/01/01 is:unread', 'SearchBuilder menangani spasi dan tanggal');

$pdo = Database::connection();
$pdo->beginTransaction();

try {
    $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)')
        ->execute(['Notif User', 'notif@example.test', password_hash('x', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO google_accounts (user_id, google_sub, email, display_name, connection_status) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, 'notif-sub', 'notif.acc@example.test', 'Akun Notif', 'connected']);
    $accountId = (int) $pdo->lastInsertId();

    NotificationService::notifyNewMessages($accountId, $userId, [[
        'gmail_message_id' => 'msg-notif-1',
        'from_name' => 'John Doe',
        'from_email' => 'john@example.com',
        'subject' => 'Hello World',
        'snippet' => 'This is a test notification snippet.',
    ]]);

    $unread = NotificationService::unreadCount($userId);
    $check($unread === 1, 'notifikasi baru tercatat');

    $list = NotificationService::listForUser($userId);
    $check(count($list) === 1 && $list[0]['title'] === 'John Doe: Hello World', 'detail notifikasi akurat');

    NotificationService::markAsRead($userId, (int) $list[0]['id']);
    $check(NotificationService::unreadCount($userId) === 0, 'notifikasi berhasil ditandai dibaca');
} finally {
    $pdo->rollBack();
}

echo "\n";
if ($failures === 0) {
    echo "Semua uji Fase 4 lulus.\n";
    exit(0);
}

echo "{$failures} uji gagal.\n";
exit(1);
