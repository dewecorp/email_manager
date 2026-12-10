<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Database;
use PDO;

final class RateLimiter
{
    public static function tooManyAttempts(string $bucket, int $max, int $windowSeconds): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT hits, reset_at FROM rate_limits WHERE bucket = ? FOR UPDATE');
            $stmt->execute([$bucket]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $now = time();

            if (!$row) {
                $pdo->prepare('INSERT INTO rate_limits (bucket, hits, reset_at, updated_at) VALUES (?, 1, ?, ?)')
                    ->execute([$bucket, date('Y-m-d H:i:s', $now + $windowSeconds), date('Y-m-d H:i:s', $now)]);
                $hits = 1;
            } elseif (strtotime((string) $row['reset_at']) <= $now) {
                $pdo->prepare('UPDATE rate_limits SET hits = 1, reset_at = ?, updated_at = ? WHERE bucket = ?')
                    ->execute([date('Y-m-d H:i:s', $now + $windowSeconds), date('Y-m-d H:i:s', $now), $bucket]);
                $hits = 1;
            } else {
                $pdo->prepare('UPDATE rate_limits SET hits = hits + 1, updated_at = ? WHERE bucket = ?')
                    ->execute([date('Y-m-d H:i:s', $now), $bucket]);
                $hits = (int) $row['hits'] + 1;
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $hits > $max;
    }

    public static function clear(string $bucket): void
    {
        Database::connection()->prepare('DELETE FROM rate_limits WHERE bucket = ?')->execute([$bucket]);
    }
}
