<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Security\AuditLogger;
use App\Security\CredentialCipher;
use App\Services\OAuth\GoogleOAuthService;
use PDO;
use Throwable;

final class AccountService
{
    public function __construct(
        private readonly CredentialCipher $cipher,
        private readonly GoogleOAuthService $oauth,
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function listForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ga.*, ac.name AS category_name, ac.color AS category_color,
                    oc.access_expires_at, oc.refresh_expires_at, oc.refresh_fail_count,
                    oc.last_refreshed_at, oc.scope,
                    (oc.refresh_token_enc IS NOT NULL) AS has_refresh_token,
                    (oc.access_token_enc IS NOT NULL) AS has_access_token,
                    (SELECT COUNT(*) FROM email_cache ec
                     WHERE ec.google_account_id = ga.id AND ec.is_unread = 1) AS unread_count
             FROM google_accounts ga
             LEFT JOIN account_categories ac ON ac.id = ga.category_id
             LEFT JOIN oauth_credentials oc ON oc.google_account_id = ga.id
             WHERE ga.user_id = ?
             ORDER BY ga.is_default DESC, ga.sort_order ASC, ga.id ASC'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findForUser(int $userId, int $accountId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ga.*, ac.name AS category_name, ac.color AS category_color,
                    oc.access_expires_at, oc.refresh_expires_at, oc.refresh_fail_count,
                    oc.last_refreshed_at, oc.scope,
                    (oc.refresh_token_enc IS NOT NULL) AS has_refresh_token,
                    (oc.access_token_enc IS NOT NULL) AS has_access_token,
                    (SELECT COUNT(*) FROM email_cache ec
                     WHERE ec.google_account_id = ga.id AND ec.is_unread = 1) AS unread_count
             FROM google_accounts ga
             LEFT JOIN account_categories ac ON ac.id = ga.category_id
             LEFT JOIN oauth_credentials oc ON oc.google_account_id = ga.id
             WHERE ga.user_id = ? AND ga.id = ?
             LIMIT 1'
        );
        $stmt->execute([$userId, $accountId]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        return $account ?: null;
    }

    /**
     * Store a completed OAuth connection.
     *
     * @param array<string, mixed> $profile
     * @param array{access_token: string, refresh_token: ?string, expires_in: int, scope: ?string, token_type: string} $tokens
     * @return array{account_id: int, email: string, is_new: bool, duplicate: bool}
     */
    public function storeConnection(
        int $userId,
        array $profile,
        array $tokens,
        string $intent,
        ?int $targetAccountId,
    ): array {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $account = null;

            if ($intent === 'reconnect' && $targetAccountId !== null) {
                $account = $this->findForUser($userId, $targetAccountId);
            }

            if ($account === null) {
                $stmt = $pdo->prepare(
                    'SELECT * FROM google_accounts WHERE user_id = ? AND (google_sub = ? OR email = ?) LIMIT 1'
                );
                $stmt->execute([$userId, (string) $profile['sub'], strtolower((string) $profile['email'])]);
                $account = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            $isNew = $account === null;
            $duplicate = !$isNew && $intent === 'add_account';
            $now = date('Y-m-d H:i:s');

            $displayName = isset($profile['name']) ? mb_substr((string) $profile['name'], 0, 150) : null;
            $avatar = isset($profile['picture']) ? mb_substr((string) $profile['picture'], 0, 500) : null;
            $email = mb_substr(strtolower((string) $profile['email']), 0, 254);

            if ($isNew) {
                $sortStmt = $pdo->prepare(
                    'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM google_accounts WHERE user_id = ?'
                );
                $sortStmt->execute([$userId]);
                $sort = (int) $sortStmt->fetchColumn();

                $count = $pdo->prepare('SELECT COUNT(*) FROM google_accounts WHERE user_id = ?');
                $count->execute([$userId]);
                $isFirst = (int) $count->fetchColumn() === 0;

                $pdo->prepare(
                    'INSERT INTO google_accounts
                        (user_id, google_sub, email, display_name, avatar_url, sort_order, is_default, is_active,
                         connection_status, last_authenticated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
                )->execute([
                    $userId,
                    mb_substr((string) $profile['sub'], 0, 64),
                    $email,
                    $displayName,
                    $avatar,
                    $sort,
                    $isFirst ? 1 : 0,
                    'connected',
                    $now,
                ]);

                $accountId = (int) $pdo->lastInsertId();

                $pdo->prepare(
                    'INSERT INTO account_settings (google_account_id, sync_enabled, notify_new_mail, next_sync_at)
                     VALUES (?, 1, 1, ?)'
                )->execute([$accountId, $now]);
            } else {
                $accountId = (int) $account['id'];
                $pdo->prepare(
                    'UPDATE google_accounts
                     SET google_sub = ?, email = ?, display_name = ?, avatar_url = ?,
                         connection_status = ?, last_authenticated_at = ?, last_error = NULL
                     WHERE id = ? AND user_id = ?'
                )->execute([
                    mb_substr((string) $profile['sub'], 0, 64),
                    $email,
                    $displayName,
                    $avatar,
                    'connected',
                    $now,
                    $accountId,
                    $userId,
                ]);
            }

            $this->saveCredentials($accountId, $userId, $tokens);

            // If Google did not issue a refresh token and we have none stored,
            // the account will need a reconnect once the access token expires.
            $stmt = $pdo->prepare('SELECT refresh_token_enc FROM oauth_credentials WHERE google_account_id = ?');
            $stmt->execute([$accountId]);
            $refreshBlob = $stmt->fetchColumn();

            if ($refreshBlob === false || $refreshBlob === null) {
                $pdo->prepare(
                    'UPDATE google_accounts SET connection_status = ?, last_error = ? WHERE id = ?'
                )->execute([
                    'needs_reauth',
                    'Google tidak mengirim refresh token. Cabut akses aplikasi di myaccount.google.com/permissions lalu hubungkan ulang.',
                    $accountId,
                ]);
            }

            $pdo->commit();

            AuditLogger::log(
                $isNew ? 'account_added' : ($duplicate ? 'account_duplicate_reconnect' : 'account_reconnected'),
                ['email' => $email],
                $userId,
                $accountId,
                'google_account',
                (string) $accountId,
            );

            return [
                'account_id' => $accountId,
                'email' => $email,
                'is_new' => $isNew,
                'duplicate' => $duplicate,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param array{access_token: string, refresh_token: ?string, expires_in: int, scope: ?string, token_type: string} $tokens */
    private function saveCredentials(int $accountId, int $userId, array $tokens): void
    {
        $pdo = Database::connection();
        $keyVersion = 1;
        $aad = CredentialCipher::aad($accountId, $userId, $keyVersion);

        $stmt = $pdo->prepare('SELECT refresh_token_enc FROM oauth_credentials WHERE google_account_id = ?');
        $stmt->execute([$accountId]);
        $existingRefresh = $stmt->fetchColumn();

        $accessEnc = $this->cipher->encrypt($tokens['access_token'], $aad);
        $refreshEnc = $tokens['refresh_token'] !== null
            ? $this->cipher->encrypt($tokens['refresh_token'], $aad)
            : ($existingRefresh !== false ? $existingRefresh : null);

        $expiresAt = date('Y-m-d H:i:s', time() + max(60, (int) $tokens['expires_in']));
        $now = date('Y-m-d H:i:s');

        $pdo->prepare(
            'INSERT INTO oauth_credentials
                (google_account_id, access_token_enc, refresh_token_enc, access_expires_at, token_type,
                 scope, key_version, refresh_fail_count, last_refreshed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)
             ON DUPLICATE KEY UPDATE
                access_token_enc = VALUES(access_token_enc),
                refresh_token_enc = VALUES(refresh_token_enc),
                access_expires_at = VALUES(access_expires_at),
                token_type = VALUES(token_type),
                scope = VALUES(scope),
                key_version = VALUES(key_version),
                refresh_fail_count = 0,
                last_refreshed_at = VALUES(last_refreshed_at)'
        )->execute([
            $accountId,
            $accessEnc,
            $refreshEnc,
            $expiresAt,
            mb_substr($tokens['token_type'], 0, 32),
            $tokens['scope'],
            $keyVersion,
            $now,
        ]);
    }

    /** @param array<string, mixed> $data */
    public function update(int $userId, int $accountId, array $data): array
    {
        $account = $this->findForUser($userId, $accountId);
        if ($account === null) {
            throw new \RuntimeException('Akun tidak ditemukan.', 404);
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $sets = [];
            $params = [];

            if (array_key_exists('nickname', $data)) {
                $nickname = trim((string) ($data['nickname'] ?? ''));
                $sets[] = 'nickname = ?';
                $params[] = $nickname === '' ? null : mb_substr($nickname, 0, 120);
            }

            if (array_key_exists('category_id', $data)) {
                $categoryId = $data['category_id'];
                if ($categoryId !== null && $categoryId !== '') {
                    $check = $pdo->prepare('SELECT id FROM account_categories WHERE id = ? AND user_id = ?');
                    $check->execute([(int) $categoryId, $userId]);
                    if ($check->fetchColumn() === false) {
                        throw new \RuntimeException('Kategori tidak valid.', 422);
                    }
                    $sets[] = 'category_id = ?';
                    $params[] = (int) $categoryId;
                } else {
                    $sets[] = 'category_id = NULL';
                }
            }

            if (array_key_exists('is_active', $data)) {
                $active = filter_var($data['is_active'], FILTER_VALIDATE_BOOL);
                $sets[] = 'is_active = ?';
                $params[] = $active ? 1 : 0;

                if (!$active) {
                    $sets[] = "connection_status = 'disabled'";
                } elseif ($account['connection_status'] === 'disabled') {
                    $sets[] = 'connection_status = ?';
                    $params[] = ($account['has_refresh_token'] || $account['has_access_token'])
                        ? 'connected'
                        : 'needs_reauth';
                }
            }

            if (array_key_exists('is_default', $data) && filter_var($data['is_default'], FILTER_VALIDATE_BOOL)) {
                $pdo->prepare('UPDATE google_accounts SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
                $sets[] = 'is_default = 1';
            }

            if ($sets !== []) {
                $params[] = $accountId;
                $params[] = $userId;
                $pdo->prepare(
                    'UPDATE google_accounts SET ' . implode(', ', $sets) . ' WHERE id = ? AND user_id = ?'
                )->execute($params);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        AuditLogger::log('account_updated', $data, $userId, $accountId, 'google_account', (string) $accountId);

        return $this->findForUser($userId, $accountId) ?? [];
    }

    public function setDefault(int $userId, int $accountId): void
    {
        $account = $this->findForUser($userId, $accountId);
        if ($account === null) {
            throw new \RuntimeException('Akun tidak ditemukan.', 404);
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE google_accounts SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('UPDATE google_accounts SET is_default = 1 WHERE id = ? AND user_id = ?')
                ->execute([$accountId, $userId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        AuditLogger::log('account_set_default', [], $userId, $accountId, 'google_account', (string) $accountId);
    }

    /** @param array<int, int|string> $ids */
    public function reorder(int $userId, array $ids): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE google_accounts SET sort_order = ? WHERE id = ? AND user_id = ?');
            $position = 1;
            foreach ($ids as $id) {
                $stmt->execute([$position++, (int) $id, $userId]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        AuditLogger::log('accounts_reordered', ['count' => count($ids)], $userId);
    }

    public function disconnect(int $userId, int $accountId): void
    {
        $account = $this->findForUser($userId, $accountId);
        if ($account === null) {
            throw new \RuntimeException('Akun tidak ditemukan.', 404);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT refresh_token_enc, key_version FROM oauth_credentials WHERE google_account_id = ?'
        );
        $stmt->execute([$accountId]);
        $credential = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($credential && $credential['refresh_token_enc'] !== null) {
            try {
                $refresh = $this->cipher->decrypt(
                    (string) $credential['refresh_token_enc'],
                    CredentialCipher::aad($accountId, $userId, (int) $credential['key_version']),
                );
                $this->oauth->revoke($refresh);
            } catch (Throwable) {
                // Revocation failure must not block local disconnect.
            }
        }

        $pdo->prepare('DELETE FROM oauth_credentials WHERE google_account_id = ?')->execute([$accountId]);
        $pdo->prepare(
            'UPDATE google_accounts SET connection_status = ?, last_error = ? WHERE id = ? AND user_id = ?'
        )->execute([
            'needs_reauth',
            'Koneksi OAuth diputus. Hubungkan ulang untuk mengakses Gmail.',
            $accountId,
            $userId,
        ]);

        AuditLogger::log('account_disconnected', [], $userId, $accountId, 'google_account', (string) $accountId);
    }

    public function delete(int $userId, int $accountId, bool $revoke = false): void
    {
        $account = $this->findForUser($userId, $accountId);
        if ($account === null) {
            throw new \RuntimeException('Akun tidak ditemukan.', 404);
        }

        if ($revoke) {
            $this->disconnect($userId, $accountId);
        }

        Database::connection()
            ->prepare('DELETE FROM google_accounts WHERE id = ? AND user_id = ?')
            ->execute([$accountId, $userId]);

        AuditLogger::log(
            'account_deleted',
            ['email' => $account['email'], 'revoked' => $revoke],
            $userId,
            null,
            'google_account',
            (string) $accountId,
        );
    }

    /** @return array<string, mixed> */
    public function statusForUser(int $userId): array
    {
        $accounts = $this->listForUser($userId);
        $now = time();

        $mapped = array_map(function (array $account) use ($now): array {
            $accessValid = $account['access_expires_at'] !== null
                && strtotime((string) $account['access_expires_at']) > $now;

            return [
                'id' => (int) $account['id'],
                'email' => $account['email'],
                'nickname' => $account['nickname'],
                'display_name' => $account['display_name'],
                'avatar_url' => $account['avatar_url'],
                'connection_status' => $account['connection_status'],
                'last_authenticated_at' => $account['last_authenticated_at'],
                'last_refreshed_at' => $account['last_refreshed_at'],
                'access_expires_at' => $account['access_expires_at'],
                'access_valid' => $accessValid,
                'has_access_token' => (bool) $account['has_access_token'],
                'has_refresh_token' => (bool) $account['has_refresh_token'],
                'refresh_fail_count' => (int) $account['refresh_fail_count'],
                'last_sync_at' => $account['last_sync_at'],
                'last_error' => $account['last_error'],
            ];
        }, $accounts);

        return [
            'accounts' => $mapped,
            'summary' => [
                'total' => count($mapped),
                'connected' => count(array_filter($mapped, fn ($a) => $a['connection_status'] === 'connected')),
                'needs_reauth' => count(array_filter($mapped, fn ($a) => $a['connection_status'] === 'needs_reauth')),
                'missing_refresh' => count(array_filter($mapped, fn ($a) => !$a['has_refresh_token'])),
            ],
        ];
    }
}
