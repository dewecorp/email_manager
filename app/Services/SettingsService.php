<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Security\AuditLogger;
use App\Services\OAuth\GoogleOAuthConfig;
use PDO;
use RuntimeException;

final class SettingsService
{
    public function __construct(private readonly GoogleOAuthConfig $googleOAuth)
    {
    }

    /** @return array<string, mixed> */
    public function profile(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name, email, role, last_login_at, created_at FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            throw new RuntimeException('Pengguna tidak ditemukan.', 404);
        }

        return $user;
    }

    /** @return array{name: string, email: string} */
    public function updateProfile(int $userId, string $name, string $email): array
    {
        $name = trim($name);
        $email = mb_strtolower(trim($email));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            throw new RuntimeException('Nama harus terdiri dari 2 sampai 120 karakter.', 422);
        }

        if ($email === '' || mb_strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Alamat email tidak valid.', 422);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $stmt->execute([$email, $userId]);

        if ($stmt->fetchColumn() !== false) {
            throw new RuntimeException('Email sudah dipakai pengguna lain.', 422);
        }

        $pdo->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')
            ->execute([$name, $email, $userId]);

        AuditLogger::log('profile_updated', ['fields' => ['name', 'email']], $userId);

        return ['name' => $name, 'email' => $email];
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword, string $confirmPassword): void
    {
        if ($currentPassword === '') {
            throw new RuntimeException('Password saat ini wajib diisi.', 422);
        }

        if (mb_strlen($newPassword) < 10) {
            throw new RuntimeException('Password baru minimal 10 karakter.', 422);
        }

        if ($newPassword !== $confirmPassword) {
            throw new RuntimeException('Konfirmasi password baru tidak cocok.', 422);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();

        if (!is_string($hash) || !password_verify($currentPassword, $hash)) {
            AuditLogger::log('password_change_failed', [], $userId);
            throw new RuntimeException('Password saat ini salah.', 422);
        }

        if (password_verify($newPassword, $hash)) {
            throw new RuntimeException('Password baru harus berbeda dari password saat ini.', 422);
        }

        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);

        AuditLogger::log('password_changed', [], $userId);
    }

    /** @return array<int, array<string, mixed>> */
    public function accounts(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ga.id, ga.email, ga.nickname, ga.display_name, ga.avatar_url,
                    ga.connection_status, ga.is_active, ga.is_default, ga.last_sync_at, ga.last_error,
                    COALESCE(acs.sync_enabled, 1) AS sync_enabled,
                    COALESCE(acs.notify_new_mail, 1) AS notify_new_mail,
                    acs.next_sync_at
             FROM google_accounts ga
             LEFT JOIN account_settings acs ON acs.google_account_id = ga.id
             WHERE ga.user_id = ?
             ORDER BY ga.sort_order ASC, ga.id ASC'
        );
        $stmt->execute([$userId]);

        return array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['is_active'] = (int) $row['is_active'] === 1;
            $row['is_default'] = (int) $row['is_default'] === 1;
            $row['sync_enabled'] = (int) $row['sync_enabled'] === 1;
            $row['notify_new_mail'] = (int) $row['notify_new_mail'] === 1;

            return $row;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<string, mixed> */
    public function updateAccountSettings(int $userId, int $accountId, array $changes): array
    {
        $check = Database::connection()->prepare(
            'SELECT id FROM google_accounts WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $check->execute([$accountId, $userId]);

        if ($check->fetchColumn() === false) {
            throw new RuntimeException('Akun tidak ditemukan.', 404);
        }

        $fields = [];
        foreach (['sync_enabled', 'notify_new_mail'] as $key) {
            if (array_key_exists($key, $changes)) {
                $fields[$key] = filter_var($changes[$key], FILTER_VALIDATE_BOOL) ? 1 : 0;
            }
        }

        if ($fields === []) {
            throw new RuntimeException('Tidak ada pengaturan akun yang dikirim.', 422);
        }

        $pdo = Database::connection();
        $exists = $pdo->prepare('SELECT google_account_id FROM account_settings WHERE google_account_id = ? LIMIT 1');
        $exists->execute([$accountId]);

        if ($exists->fetchColumn() === false) {
            $pdo->prepare(
                'INSERT INTO account_settings (google_account_id, sync_enabled, notify_new_mail, next_sync_at)
                 VALUES (?, ?, ?, ?)'
            )->execute([
                $accountId,
                $fields['sync_enabled'] ?? 1,
                $fields['notify_new_mail'] ?? 1,
                ($fields['sync_enabled'] ?? 1) === 1 ? date('Y-m-d H:i:s') : null,
            ]);
        } else {
            $sets = [];
            $params = [];
            foreach ($fields as $key => $value) {
                $sets[] = $key . ' = ?';
                $params[] = $value;
            }

            if (($fields['sync_enabled'] ?? 0) === 1) {
                $sets[] = 'next_sync_at = COALESCE(next_sync_at, ?)';
                $params[] = date('Y-m-d H:i:s');
            }

            $params[] = $accountId;
            $pdo->prepare('UPDATE account_settings SET ' . implode(', ', $sets) . ' WHERE google_account_id = ?')
                ->execute($params);
        }

        AuditLogger::log('account_settings_updated', $fields, $userId, $accountId, 'google_account', (string) $accountId);

        return $fields;
    }

    /** @return array<int, array<string, mixed>> */
    public function sessions(int $userId): array
    {
        $currentId = hash('sha256', session_id());
        $stmt = Database::connection()->prepare(
            'SELECT id, ip, user_agent, last_activity_at, created_at, expires_at
             FROM user_sessions
             WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ?
             ORDER BY last_activity_at DESC'
        );
        $stmt->execute([$userId, date('Y-m-d H:i:s')]);

        return array_map(static function (array $row) use ($currentId): array {
            $ip = $row['ip'] !== null ? @inet_ntop((string) $row['ip']) : null;

            return [
                'id' => (string) $row['id'],
                'ip' => is_string($ip) ? $ip : '',
                'user_agent' => (string) ($row['user_agent'] ?? ''),
                'last_activity_at' => (string) $row['last_activity_at'],
                'created_at' => (string) $row['created_at'],
                'expires_at' => (string) $row['expires_at'],
                'current' => hash_equals($currentId, (string) $row['id']),
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function revokeSession(int $userId, string $sessionId): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/i', $sessionId)) {
            throw new RuntimeException('Sesi tidak valid.', 422);
        }

        if (hash_equals(hash('sha256', session_id()), strtolower($sessionId))) {
            throw new RuntimeException('Gunakan tombol keluar untuk mengakhiri sesi saat ini.', 422);
        }

        $stmt = Database::connection()->prepare(
            'UPDATE user_sessions SET revoked_at = ? WHERE id = ? AND user_id = ? AND revoked_at IS NULL'
        );
        $stmt->execute([date('Y-m-d H:i:s'), $sessionId, $userId]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Sesi tidak ditemukan atau sudah berakhir.', 404);
        }

        AuditLogger::log('session_revoked', ['session' => substr($sessionId, 0, 12)], $userId);
    }

    public function revokeOtherSessions(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'UPDATE user_sessions SET revoked_at = ?
             WHERE user_id = ? AND revoked_at IS NULL AND id <> ?'
        );
        $stmt->execute([date('Y-m-d H:i:s'), $userId, hash('sha256', session_id())]);

        AuditLogger::log('other_sessions_revoked', ['count' => $stmt->rowCount()], $userId);

        return $stmt->rowCount();
    }

    /** @return array<string, mixed> */
    public function oauthStatus(): array
    {
        $values = $this->googleOAuth->values();
        $config = (array) config('google', []);
        $clientId = $values['client_id'];
        $secret = $values['client_secret'];
        $redirectUri = $values['redirect_uri'];

        return [
            'configured' => $values['client_id'] !== '' && $secret !== '' && $redirectUri !== '',
            'client_id' => $clientId === ''
                ? ''
                : mb_substr($clientId, 0, 18) . '…' . mb_substr($clientId, -18),
            'client_id_full' => $clientId,
            'secret_set' => $secret !== '',
            'redirect_uri' => $redirectUri,
            'default_redirect_uri' => $this->googleOAuth->defaultRedirectUri(),
            'source' => $values['source'],
            'updated_at' => $values['updated_at'],
            'stored' => $this->googleOAuth->hasStoredCredentials(),
            'scopes' => array_values((array) ($config['scopes'] ?? [])),
        ];
    }

    /** @param array<string, mixed> $input */
    public function saveOAuthCredentials(int $userId, array $input): array
    {
        $result = $this->googleOAuth->save($input);

        AuditLogger::log('oauth_credentials_updated', [
            'client_id_suffix' => substr($result['values']['client_id'], -12),
            'secret_changed' => $result['secret_changed'],
            'redirect_uri' => $result['values']['redirect_uri'],
        ], $userId, null, 'application', null);

        return $this->oauthStatus();
    }

    public function resetOAuthCredentials(int $userId): array
    {
        $this->googleOAuth->reset();
        AuditLogger::log('oauth_credentials_reset', [], $userId, null, 'application', null);

        return $this->oauthStatus();
    }
}
