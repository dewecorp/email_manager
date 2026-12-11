<?php

declare(strict_types=1);

namespace App\Services\OAuth;

use App\Core\Database;
use App\Security\CredentialCipher;
use PDO;
use Throwable;

final class TokenService
{
    public function __construct(
        private readonly CredentialCipher $cipher,
        private readonly GoogleOAuthService $oauth,
    ) {
    }

    /**
     * Return a valid access token for an account, refreshing it when needed.
     *
     * @param array<string, mixed> $account Row from google_accounts (must contain id, user_id)
     */
    public function getValidAccessToken(array $account): string
    {
        $accountId = (int) $account['id'];
        $userId = (int) $account['user_id'];

        $credential = $this->credential($accountId);
        if ($credential === null) {
            throw new OAuthException('Akun belum terhubung. Hubungkan ulang akun.', 'not_connected', true);
        }

        $aad = CredentialCipher::aad($accountId, $userId, (int) $credential['key_version']);

        if ($credential['access_token_enc'] !== null && $credential['access_expires_at'] !== null) {
            $expiresAt = strtotime((string) $credential['access_expires_at']);
            if ($expiresAt !== false && $expiresAt > time() + 120) {
                return $this->decryptToken((string) $credential['access_token_enc'], $aad);
            }
        }

        if ($credential['refresh_token_enc'] === null) {
            $this->markNeedsReauth($accountId, 'Access token kedaluwarsa dan tidak ada refresh token. Hubungkan ulang akun.');
            throw new OAuthException('Access token kedaluwarsa dan tidak ada refresh token. Hubungkan ulang akun.', 'needs_reauth', true);
        }

        $lockName = 'em_tok_' . $accountId;
        $lockStmt = Database::connection()->prepare('SELECT GET_LOCK(?, 5)');
        $lockStmt->execute([$lockName]);
        $acquired = (int) $lockStmt->fetchColumn();
        if ($acquired !== 1) {
            throw new OAuthException('Token sedang diperbarui. Coba lagi sebentar.', 'token_locked');
        }

        try {
            $credential = $this->credential($accountId);
            if ($credential === null) {
                throw new OAuthException('Kredensial akun tidak ditemukan.', 'not_connected', true);
            }

            $aad = CredentialCipher::aad($accountId, $userId, (int) $credential['key_version']);

            if ($credential['access_token_enc'] !== null && $credential['access_expires_at'] !== null) {
                $expiresAt = strtotime((string) $credential['access_expires_at']);
                if ($expiresAt !== false && $expiresAt > time() + 120) {
                    return $this->decryptToken((string) $credential['access_token_enc'], $aad);
                }
            }

            if ($credential['refresh_token_enc'] === null) {
                $this->markNeedsReauth($accountId, 'Tidak ada refresh token. Hubungkan ulang akun.');
                throw new OAuthException('Tidak ada refresh token. Hubungkan ulang akun.', 'needs_reauth', true);
            }

            $refreshToken = $this->decryptToken((string) $credential['refresh_token_enc'], $aad);

            try {
                $tokens = $this->oauth->refreshToken($refreshToken);
            } catch (OAuthException $e) {
                if ($e->needsReauth) {
                    $this->markNeedsReauth($accountId, $e->getMessage());
                }
                throw $e;
            }

            $newAad = CredentialCipher::aad($accountId, $userId, (int) $credential['key_version']);
            $accessEnc = $this->cipher->encrypt($tokens['access_token'], $newAad);
            $refreshEnc = $tokens['refresh_token'] !== null
                ? $this->cipher->encrypt($tokens['refresh_token'], $newAad)
                : $credential['refresh_token_enc'];

            $expiresAt = date('Y-m-d H:i:s', time() + max(60, (int) $tokens['expires_in']));

            Database::connection()->prepare(
                'UPDATE oauth_credentials
                 SET access_token_enc = ?, refresh_token_enc = ?, access_expires_at = ?,
                     token_type = ?, scope = COALESCE(?, scope), refresh_fail_count = 0,
                     last_refreshed_at = ?
                 WHERE google_account_id = ?'
            )->execute([
                $accessEnc,
                $refreshEnc,
                $expiresAt,
                mb_substr($tokens['token_type'], 0, 32),
                $tokens['scope'],
                date('Y-m-d H:i:s'),
                $accountId,
            ]);

            Database::connection()->prepare(
                "UPDATE google_accounts SET connection_status = 'connected', last_error = NULL WHERE id = ?"
            )->execute([$accountId]);

            return $tokens['access_token'];
        } finally {
            $release = Database::connection()->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

    private function decryptToken(string $blob, string $aad): string
    {
        try {
            return $this->cipher->decrypt($blob, $aad);
        } catch (Throwable $e) {
            throw new OAuthException(
                'Kredensial akun tidak bisa dibuka. Kemungkinan APP_KEY berubah atau data berasal dari instalasi lain. Hubungkan ulang akun Google.',
                'credential_unreadable',
                true,
            );
        }
    }

    /** @return array<string, mixed>|null */
    private function credential(int $accountId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM oauth_credentials WHERE google_account_id = ? LIMIT 1'
        );
        $stmt->execute([$accountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function markNeedsReauth(int $accountId, string $message): void
    {
        Database::connection()->prepare(
            "UPDATE oauth_credentials SET refresh_fail_count = refresh_fail_count + 1 WHERE google_account_id = ?"
        )->execute([$accountId]);

        Database::connection()->prepare(
            "UPDATE google_accounts SET connection_status = 'needs_reauth', last_error = ? WHERE id = ?"
        )->execute([mb_substr($message, 0, 1000), $accountId]);
    }
}
