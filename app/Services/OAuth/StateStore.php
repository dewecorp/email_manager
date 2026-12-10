<?php

declare(strict_types=1);

namespace App\Services\OAuth;

use App\Core\Database;
use App\Security\CredentialCipher;
use PDO;

final class StateStore
{
    public function __construct(private readonly CredentialCipher $cipher)
    {
    }

    /** @return array{state: string, verifier: string} */
    public function create(
        int $userId,
        string $intent,
        ?int $targetAccountId,
        string $redirectAfter,
        int $ttlSeconds = 600,
    ): array {
        $state = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $hash = hash('sha256', $state);

        $encryptedVerifier = $this->cipher->encrypt($verifier, 'oauth_state:' . $hash);

        Database::connection()->prepare(
            'INSERT INTO oauth_states (id, user_id, code_verifier_enc, intent, target_account_id, redirect_after, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $hash,
            $userId,
            $encryptedVerifier,
            $intent,
            $targetAccountId,
            mb_substr($redirectAfter, 0, 255),
            date('Y-m-d H:i:s', time() + $ttlSeconds),
            date('Y-m-d H:i:s'),
        ]);

        return ['state' => $state, 'verifier' => $verifier];
    }

    /**
     * @return array{verifier: string, intent: string, target_account_id: ?int, redirect_after: string}|null
     */
    public function consume(string $state, int $userId): ?array
    {
        $hash = hash('sha256', $state);
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT * FROM oauth_states WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([$hash, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || $row['consumed_at'] !== null || strtotime((string) $row['expires_at']) <= time()) {
            return null;
        }

        $pdo->prepare('UPDATE oauth_states SET consumed_at = ? WHERE id = ? AND consumed_at IS NULL')
            ->execute([date('Y-m-d H:i:s'), $hash]);

        try {
            $verifier = $this->cipher->decrypt((string) $row['code_verifier_enc'], 'oauth_state:' . $hash);
        } catch (\Throwable) {
            return null;
        }

        return [
            'verifier' => $verifier,
            'intent' => (string) $row['intent'],
            'target_account_id' => $row['target_account_id'] !== null ? (int) $row['target_account_id'] : null,
            'redirect_after' => (string) ($row['redirect_after'] ?: '/accounts'),
        ];
    }
}
