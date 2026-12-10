<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Core\Database;
use App\Core\Logger;
use App\Security\BackupCipher;
use PDO;
use RuntimeException;
use Throwable;

final class BackupService
{
    private const BACKUP_VERSION = '1.0';

    /**
     * @return array{filename: string, path: string, size: int}
     */
    public static function create(int $userId, string $password, bool $includeCredentials = true): array
    {
        $pdo = Database::connection();

        $user = $pdo->prepare('SELECT id, name, email, role, is_active, created_at FROM users WHERE id = ?');
        $user->execute([$userId]);
        $userData = $user->fetch(PDO::FETCH_ASSOC);

        $accounts = $pdo->prepare('SELECT * FROM google_accounts WHERE user_id = ?');
        $accounts->execute([$userId]);
        $accountsData = $accounts->fetchAll(PDO::FETCH_ASSOC);

        $accountIds = array_column($accountsData, 'id');
        $credentialsData = [];
        $settingsData = [];
        $categoriesData = [];

        if ($accountIds !== []) {
            $placeholders = implode(',', array_fill(0, count($accountIds), '?'));

            if ($includeCredentials) {
                $cred = $pdo->prepare('SELECT * FROM oauth_credentials WHERE google_account_id IN (' . $placeholders . ')');
                $cred->execute($accountIds);
                $credentialsData = $cred->fetchAll(PDO::FETCH_ASSOC);
            }

            $sett = $pdo->prepare('SELECT * FROM account_settings WHERE google_account_id IN (' . $placeholders . ')');
            $sett->execute($accountIds);
            $settingsData = $sett->fetchAll(PDO::FETCH_ASSOC);
        }

        $cat = $pdo->prepare('SELECT * FROM account_categories WHERE user_id = ?');
        $cat->execute([$userId]);
        $categoriesData = $cat->fetchAll(PDO::FETCH_ASSOC);

        $payload = [
            'version' => self::BACKUP_VERSION,
            'created_at' => date('c'),
            'user' => $userData,
            'accounts' => $accountsData,
            'credentials' => $credentialsData,
            'settings' => $settingsData,
            'categories' => $categoriesData,
            'include_credentials' => $includeCredentials,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Gagal menyusun data backup.');
        }

        $encrypted = BackupCipher::encrypt($json, $password);

        $manifest = [
            'version' => self::BACKUP_VERSION,
            'created_at' => date('c'),
            'include_credentials' => $includeCredentials,
            'salt' => base64_encode($encrypted['salt']),
            'nonce' => base64_encode($encrypted['nonce']),
            'tag' => base64_encode($encrypted['tag']),
        ];

        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'em_backup_' . bin2hex(random_bytes(8));
        if (!mkdir($tmpDir, 0755, true)) {
            throw new RuntimeException('Gagal membuat direktori sementara backup.');
        }

        $manifestPath = $tmpDir . DIRECTORY_SEPARATOR . 'manifest.json';
        $dataPath = $tmpDir . DIRECTORY_SEPARATOR . 'data.enc';

        file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        file_put_contents($dataPath, $encrypted['ciphertext']);

        $zipFilename = 'email_manager_backup_' . date('Ymd_His') . '.emgm.zip';
        $zipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $zipFilename;

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat file arsip ZIP backup.');
        }

        $zip->addFile($manifestPath, 'manifest.json');
        $zip->addFile($dataPath, 'data.enc');
        $zip->close();

        @unlink($manifestPath);
        @unlink($dataPath);
        @rmdir($tmpDir);

        return [
            'filename' => $zipFilename,
            'path' => $zipPath,
            'size' => filesize($zipPath) ?: 0,
        ];
    }

    /** @return array<string, mixed> */
    public static function restore(int $userId, string $zipPath, string $password): array
    {
        if (!is_file($zipPath)) {
            throw new RuntimeException('File backup tidak ditemukan.');
        }

        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'em_restore_' . bin2hex(random_bytes(8));
        if (!mkdir($tmpDir, 0755, true)) {
            throw new RuntimeException('Gagal menyiapkan direktori pemulihan.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('File arsip backup tidak valid.');
        }

        $zip->extractTo($tmpDir);
        $zip->close();

        $manifestPath = $tmpDir . DIRECTORY_SEPARATOR . 'manifest.json';
        $dataPath = $tmpDir . DIRECTORY_SEPARATOR . 'data.enc';

        if (!is_file($manifestPath) || !is_file($dataPath)) {
            self::cleanupDir($tmpDir);
            throw new RuntimeException('Arsip backup tidak lengkap (manifest atau data hilang).');
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $ciphertext = (string) file_get_contents($dataPath);

        self::cleanupDir($tmpDir);

        if (!is_array($manifest) || !isset($manifest['salt'], $manifest['nonce'], $manifest['tag'])) {
            throw new RuntimeException('Manifest backup tidak valid.');
        }

        $salt = base64_decode((string) $manifest['salt'], true);
        $nonce = base64_decode((string) $manifest['nonce'], true);
        $tag = base64_decode((string) $manifest['tag'], true);

        if ($salt === false || $nonce === false || $tag === false) {
            throw new RuntimeException('Format kriptografi backup rusak.');
        }

        $json = BackupCipher::decrypt($ciphertext, $password, $salt, $nonce, $tag);
        $payload = json_decode($json, true);

        if (!is_array($payload) || !isset($payload['accounts'])) {
            throw new RuntimeException('Data payload backup tidak valid.');
        }

        $pdo = Database::connection();
        $inTransaction = $pdo->inTransaction();
        if (!$inTransaction) {
            $pdo->beginTransaction();
        }

        try {
            // Restore categories first
            $catMap = [];
            foreach ((array) ($payload['categories'] ?? []) as $cat) {
                $stmt = $pdo->prepare(
                    'INSERT INTO account_categories (user_id, name, color, sort_order)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE color = VALUES(color)'
                );
                $stmt->execute([$userId, $cat['name'], $cat['color'], $cat['sort_order'] ?? 0]);
                $catMap[$cat['id']] = $pdo->lastInsertId();
            }

            $restoredAccounts = 0;
            $restoredCredentials = 0;

            foreach ((array) $payload['accounts'] as $acc) {
                $oldAccountId = $acc['id'];
                $categoryId = isset($acc['category_id']) && isset($catMap[$acc['category_id']]) ? $catMap[$acc['category_id']] : null;

                $stmt = $pdo->prepare(
                    'INSERT INTO google_accounts
                        (user_id, google_sub, email, nickname, display_name, avatar_url, category_id, is_active, is_default, connection_status, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        nickname = VALUES(nickname),
                        display_name = VALUES(display_name),
                        avatar_url = VALUES(avatar_url),
                        category_id = VALUES(category_id),
                        is_active = VALUES(is_active),
                        is_default = VALUES(is_default),
                        connection_status = VALUES(connection_status)'
                );
                $stmt->execute([
                    $userId,
                    $acc['google_sub'],
                    $acc['email'],
                    $acc['nickname'] ?? null,
                    $acc['display_name'] ?? null,
                    $acc['avatar_url'] ?? null,
                    $categoryId,
                    $acc['is_active'] ?? 1,
                    $acc['is_default'] ?? 0,
                    $acc['connection_status'] ?? 'needs_reauth',
                    $acc['sort_order'] ?? 0,
                ]);

                $newAccountId = (int) $pdo->lastInsertId();
                if ($newAccountId === 0) {
                    $findAcc = $pdo->prepare('SELECT id FROM google_accounts WHERE user_id = ? AND email = ? LIMIT 1');
                    $findAcc->execute([$userId, $acc['email']]);
                    $newAccountId = (int) $findAcc->fetchColumn();
                }
                $restoredAccounts++;

                // Restore credentials if present
                foreach ((array) ($payload['credentials'] ?? []) as $cred) {
                    if ((int) $cred['google_account_id'] === (int) $oldAccountId) {
                        $pdo->prepare(
                            'INSERT INTO oauth_credentials
                                (google_account_id, access_token_enc, refresh_token_enc, key_version, access_expires_at, refresh_expires_at, scope)
                             VALUES (?, ?, ?, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE
                                access_token_enc = VALUES(access_token_enc),
                                refresh_token_enc = VALUES(refresh_token_enc),
                                key_version = VALUES(key_version),
                                access_expires_at = VALUES(access_expires_at),
                                refresh_expires_at = VALUES(refresh_expires_at),
                                scope = VALUES(scope)'
                        )->execute([
                            $newAccountId,
                            $cred['access_token_enc'],
                            $cred['refresh_token_enc'],
                            $cred['key_version'] ?? 1,
                            $cred['access_expires_at'] ?? null,
                            $cred['refresh_expires_at'] ?? null,
                            $cred['scope'] ?? null,
                        ]);
                        $restoredCredentials++;
                    }
                }

                // Restore settings
                foreach ((array) ($payload['settings'] ?? []) as $set) {
                    if ((int) $set['google_account_id'] === (int) $oldAccountId) {
                        $pdo->prepare(
                            'INSERT INTO account_settings
                                (google_account_id, sync_enabled, notify_new_mail, next_sync_at)
                             VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE
                                sync_enabled = VALUES(sync_enabled),
                                notify_new_mail = VALUES(notify_new_mail)'
                        )->execute([
                            $newAccountId,
                            $set['sync_enabled'] ?? 1,
                            $set['notify_new_mail'] ?? 1,
                            $set['next_sync_at'] ?? null,
                        ]);
                    }
                }
            }

            if (!$inTransaction) {
                $pdo->commit();
            }
            Logger::info('Backup dipulihkan', ['user_id' => $userId, 'accounts' => $restoredAccounts]);

            return [
                'accounts' => $restoredAccounts,
                'credentials' => $restoredCredentials,
            ];
        } catch (Throwable $e) {
            if (!$inTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_file($path)) {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
