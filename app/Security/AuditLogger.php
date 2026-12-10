<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Database;

final class AuditLogger
{
    public static function log(
        string $action,
        array $meta = [],
        ?int $userId = null,
        ?int $googleAccountId = null,
        ?string $entityType = null,
        ?string $entityId = null,
    ): void {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        Database::connection()->prepare(
            'INSERT INTO audit_logs (user_id, google_account_id, action, entity_type, entity_id, ip, user_agent, meta, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $userId,
            $googleAccountId,
            $action,
            $entityType,
            $entityId,
            @inet_pton($ip) ?: null,
            mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            date('Y-m-d H:i:s'),
        ]);
    }
}
