<?php

declare(strict_types=1);

namespace App\Services\Gmail;

use App\Core\Database;
use PDO;

final class NotificationService
{
    /** @return array<int, array<string, mixed>> */
    public static function listForUser(int $userId, int $limit = 20): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT n.*, ga.email AS account_email
             FROM email_notifications n
             INNER JOIN google_accounts ga ON ga.id = n.google_account_id
             WHERE n.user_id = ?
             ORDER BY n.created_at DESC
             LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function unreadCount(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM email_notifications WHERE user_id = ? AND is_read = 0'
        );
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    public static function markAsRead(int $userId, ?int $notificationId = null): void
    {
        $pdo = Database::connection();
        if ($notificationId !== null) {
            $pdo->prepare('UPDATE email_notifications SET is_read = 1 WHERE user_id = ? AND id = ?')
                ->execute([$userId, $notificationId]);
        } else {
            $pdo->prepare('UPDATE email_notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')
                ->execute([$userId]);
        }
    }

    public static function notifyNewMessages(int $accountId, int $userId, array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO email_notifications (google_account_id, user_id, gmail_message_id, title, body, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
        foreach ($messages as $msg) {
            $messageId = (string) ($msg['gmail_message_id'] ?? '');
            if ($messageId === '') {
                continue;
            }

            $from = (string) ($msg['from_name'] !== '' ? $msg['from_name'] : $msg['from_email']);
            $subject = (string) ($msg['subject'] ?? '(tanpa subjek)');
            $snippet = mb_substr((string) ($msg['snippet'] ?? ''), 0, 150);

            $stmt->execute([
                $accountId,
                $userId,
                $messageId,
                mb_substr($from . ': ' . $subject, 0, 255),
                $snippet,
                $now,
            ]);
        }
    }
}
