<?php

declare(strict_types=1);

namespace App\Services\Drive;

use App\Core\Database;
use App\Core\Logger;
use App\Services\OAuth\OAuthException;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Exception as GoogleServiceException;
use PDO;
use Throwable;

final class DriveSyncService
{
    private const PAGE_SIZE = 1000;
    private const MAX_PAGES = 200;
    private const FILE_FIELDS = DriveFileMapper::FILE_FIELDS;
    private const CHANGE_FIELDS = 'nextPageToken,newStartPageToken,'
        . 'changes(fileId,removed,file(' . self::FILE_FIELDS . '))';

    public function __construct(
        private readonly DriveServiceFactory $factory,
        private readonly DriveCache $cache,
    ) {
    }

    /**
     * @return array{status: string, account_id: int, fetched: int, removed: int, message: string}
     */
    public function syncAccount(int $userId, int $accountId, bool $forceFull = false): array
    {
        $account = $this->accountForUser($userId, $accountId);

        if ($account === null) {
            return $this->result('skipped', $accountId, 0, 0, 'Akun tidak ditemukan.');
        }

        return $this->run($account, $forceFull);
    }

    /**
     * @return array{status: string, account_id: int, fetched: int, removed: int, message: string}
     */
    public function syncById(int $accountId, bool $forceFull = false): array
    {
        $account = $this->account($accountId);

        if ($account === null) {
            return $this->result('skipped', $accountId, 0, 0, 'Akun tidak ditemukan.');
        }

        return $this->run($account, $forceFull);
    }

    /**
     * Sinkronkan semua akun Drive milik satu user.
     *
     * @return array<int, array{status: string, account_id: int, fetched: int, removed: int, message: string}>
     */
    public function syncUser(int $userId, bool $forceFull = false): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT ga.*, oc.scope, oc.access_expires_at, oc.refresh_expires_at,
                    (oc.refresh_token_enc IS NOT NULL) AS has_refresh_token
             FROM google_accounts ga
             LEFT JOIN oauth_credentials oc ON oc.google_account_id = ga.id
             WHERE ga.user_id = ? AND ga.is_active = 1 AND ga.connection_status = 'connected'
             ORDER BY ga.is_default DESC, ga.sort_order ASC, ga.id ASC"
        );
        $stmt->execute([$userId]);

        $results = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $account) {
            $results[] = $this->run($account, $forceFull);
        }

        return $results;
    }

    /**
     * Sinkronkan semua akun Drive yang terhubung (untuk cron/CLI).
     *
     * @return array<int, array{status: string, account_id: int, fetched: int, removed: int, message: string}>
     */
    public function syncAllConnected(bool $forceFull = false): array
    {
        $stmt = Database::connection()->query(
            "SELECT ga.*, oc.scope, oc.access_expires_at, oc.refresh_expires_at,
                    (oc.refresh_token_enc IS NOT NULL) AS has_refresh_token
             FROM google_accounts ga
             LEFT JOIN oauth_credentials oc ON oc.google_account_id = ga.id
             WHERE ga.is_active = 1 AND ga.connection_status = 'connected'
             ORDER BY ga.user_id ASC, ga.is_default DESC, ga.sort_order ASC, ga.id ASC"
        );

        $results = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $account) {
            $results[] = $this->run($account, $forceFull);
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $account
     * @return array{status: string, account_id: int, fetched: int, removed: int, message: string}
     */
    private function run(array $account, bool $forceFull): array
    {
        $accountId = (int) $account['id'];
        $userId = (int) $account['user_id'];

        if ($account['connection_status'] !== 'connected') {
            return $this->result('skipped', $accountId, 0, 0, 'Akun belum terhubung.');
        }

        if (!$this->hasDriveScope($account['scope'] ?? null)) {
            $this->saveError($accountId, 'Akun belum memberi izin Google Drive. Klik Reconnect pada akun ini.');
            return $this->result('failed', $accountId, 0, 0, 'Izin Drive belum diberikan. Reconnect akun diperlukan.');
        }

        $lockName = 'em_drive_' . $accountId;
        $lock = Database::connection()->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            return $this->result('skipped', $accountId, 0, 0, 'Sinkronisasi Drive akun ini sedang berjalan.');
        }

        $fetched = 0;
        $removed = 0;

        try {
            $drive = $this->factory->forAccount($userId, $accountId);
            $rootFolderId = $this->resolveRootId($drive, $accountId);
            $state = $this->state($accountId);
            $token = $state['page_token'] ?? null;

            if ($token === null || $forceFull) {
                [$fetched, $removed] = $this->fullSync($drive, $accountId, $rootFolderId);
                $start = $drive->changes->getStartPageToken(['supportsAllDrives' => true]);
                $token = $start->getStartPageToken();
            } else {
                try {
                    [$fetched, $removed, $token] = $this->deltaSync($drive, $accountId, $token, $rootFolderId);
                } catch (GoogleServiceException $e) {
                    if ((int) $e->getCode() !== 410) {
                        throw $e;
                    }
                    Logger::info('Page token Drive kedaluwarsa, fallback full sync', ['account_id' => $accountId]);
                    [$fetched, $removed] = $this->fullSync($drive, $accountId, $rootFolderId);
                    $start = $drive->changes->getStartPageToken(['supportsAllDrives' => true]);
                    $token = $start->getStartPageToken();
                }
            }

            $this->refreshQuota($drive, $accountId);
            $this->saveState(
                $accountId,
                $token,
                $rootFolderId,
                null,
                $this->cache->countsForUser($userId, ['account_ids' => [$accountId]])['total'],
            );

            return $this->result(
                'success',
                $accountId,
                $fetched,
                $removed,
                sprintf('%d file diperbarui.', $fetched),
            );
        } catch (OAuthException $e) {
            $this->saveError($accountId, $e->getMessage());
            return $this->result('failed', $accountId, 0, 0, $e->getMessage());
        } catch (DriveException $e) {
            $this->saveError($accountId, $e->getMessage());
            return $this->result('failed', $accountId, 0, 0, $e->getMessage());
        } catch (GoogleServiceException $e) {
            $message = $this->mapGoogleMessage($e);
            $this->saveError($accountId, $message);
            return $this->result('failed', $accountId, 0, 0, $message);
        } catch (Throwable $e) {
            Logger::error('Sinkronisasi Drive gagal', ['account_id' => $accountId, 'error' => $e->getMessage()]);
            $this->saveError($accountId, 'Sinkronisasi Drive gagal.');
            return $this->result('failed', $accountId, 0, 0, 'Sinkronisasi Drive gagal.');
        } finally {
            Database::connection()->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function fullSync(Drive $drive, int $accountId, ?string $rootFolderId): array
    {
        $startedAt = (string) Database::connection()->query('SELECT NOW()')->fetchColumn();
        $fetched = 0;

        foreach (['trashed = false', 'trashed = true', 'sharedWithMe = true and trashed = false'] as $query) {
            $pageToken = null;
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $params = [
                    'q' => $query,
                    'pageSize' => self::PAGE_SIZE,
                    'fields' => 'nextPageToken,files(' . self::FILE_FIELDS . ')',
                    'supportsAllDrives' => true,
                    'includeItemsFromAllDrives' => true,
                    'spaces' => 'drive',
                ];
                if ($pageToken !== null) {
                    $params['pageToken'] = $pageToken;
                }

                $list = $drive->files->listFiles($params);

                foreach ($list->getFiles() ?? [] as $file) {
                    $this->cache->upsert($accountId, DriveFileMapper::normalize($file, $rootFolderId));
                    $fetched++;
                }

                $pageToken = $list->getNextPageToken();
                if ($pageToken === null || $pageToken === '') {
                    break;
                }
            }
        }

        $removed = $this->cache->markStaleBefore($accountId, $startedAt);

        return [$fetched, $removed];
    }

    /**
     * @return array{0: int, 1: int, 2: string}
     */
    private function deltaSync(Drive $drive, int $accountId, string $pageToken, ?string $rootFolderId): array
    {
        $fetched = 0;
        $removed = 0;
        $next = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $changes = $drive->changes->listChanges($pageToken, [
                'pageSize' => self::PAGE_SIZE,
                'fields' => self::CHANGE_FIELDS,
                'includeRemoved' => true,
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
            ]);

            foreach ($changes->getChanges() ?? [] as $change) {
                $fileId = (string) $change->getFileId();

                if ($change->getRemoved()) {
                    $this->cache->delete($accountId, $fileId);
                    $removed++;
                    continue;
                }

                $file = $change->getFile();
                if ($file instanceof DriveFile) {
                    $this->cache->upsert($accountId, DriveFileMapper::normalize($file, $rootFolderId));
                    $fetched++;
                }
            }

            $next = $changes->getNewStartPageToken();
            $pageToken = (string) $changes->getNextPageToken();

            if ($pageToken === '' || $next !== null) {
                break;
            }
        }

        return [$fetched, $removed, (string) ($next ?? $pageToken)];
    }

    /** @param array<string, mixed> $account */
    private function refreshQuota(Drive $drive, int $accountId): void
    {
        try {
            $about = $drive->about->get(['fields' => 'storageQuota']);
            $quota = $about->getStorageQuota();

            Database::connection()->prepare(
                'INSERT INTO drive_quota
                    (google_account_id, limit_bytes, usage_bytes, usage_in_drive, usage_in_trash, refreshed_at)
                 VALUES (?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    limit_bytes = VALUES(limit_bytes), usage_bytes = VALUES(usage_bytes),
                    usage_in_drive = VALUES(usage_in_drive), usage_in_trash = VALUES(usage_in_trash),
                    refreshed_at = NOW()'
            )->execute([
                $accountId,
                $this->toInt($quota?->getLimit()),
                $this->toInt($quota?->getUsage()),
                $this->toInt($quota?->getUsageInDrive()),
                $this->toInt($quota?->getUsageInDriveTrash()),
            ]);
        } catch (Throwable $e) {
            Logger::error('Gagal mengambil kuota Drive', ['account_id' => $accountId, 'error' => $e->getMessage()]);
        }
    }

    /** @param array<string, mixed> $account */
    public function refreshQuotaForAccount(array $account): void
    {
        $userId = (int) $account['user_id'];
        $accountId = (int) $account['id'];

        $this->refreshQuota($this->factory->forAccount($userId, $accountId), $accountId);
    }

    /** @return array{page_token: ?string, root_folder_id: ?string, last_sync_at: ?string}|null */
    private function state(int $accountId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT page_token, root_folder_id, last_sync_at FROM drive_sync_state WHERE google_account_id = ? LIMIT 1'
        );
        $stmt->execute([$accountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function rootFolderId(int $accountId): ?string
    {
        $stmt = Database::connection()->prepare(
            'SELECT root_folder_id FROM drive_sync_state WHERE google_account_id = ? LIMIT 1'
        );
        $stmt->execute([$accountId]);
        $value = $stmt->fetchColumn();

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function resolveRootId(Drive $drive, int $accountId): ?string
    {
        try {
            $root = $drive->files->get('root', [
                'fields' => 'id',
                'supportsAllDrives' => true,
            ]);
            $id = $root instanceof DriveFile ? (string) $root->getId() : '';
            if ($id !== '') {
                return $id;
            }
        } catch (Throwable $e) {
            Logger::error('Gagal resolve folder root Drive', ['account_id' => $accountId, 'error' => $e->getMessage()]);
        }

        return $this->rootFolderId($accountId);
    }

    private function saveState(
        int $accountId,
        ?string $pageToken,
        ?string $rootFolderId,
        ?string $error,
        int $filesCached,
    ): void {
        Database::connection()->prepare(
            'INSERT INTO drive_sync_state (google_account_id, page_token, root_folder_id, last_sync_at, last_error, files_cached)
             VALUES (?, ?, ?, NOW(), ?, ?)
             ON DUPLICATE KEY UPDATE
                page_token = VALUES(page_token), root_folder_id = VALUES(root_folder_id), last_sync_at = NOW(),
                last_error = VALUES(last_error), files_cached = VALUES(files_cached)'
        )->execute([$accountId, $pageToken, $rootFolderId, $error, $filesCached]);
    }

    private function saveError(int $accountId, string $message): void
    {
        Database::connection()->prepare(
            'INSERT INTO drive_sync_state (google_account_id, last_error)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE last_error = VALUES(last_error)'
        )->execute([$accountId, mb_substr($message, 0, 500)]);
    }

    public function hasDriveScope(?string $scope): bool
    {
        if ($scope === null || trim($scope) === '') {
            return false;
        }

        return str_contains($scope, 'auth/drive');
    }

    private function mapGoogleMessage(GoogleServiceException $e): string
    {
        if ((int) $e->getCode() === 401) {
            return 'Token Google tidak valid. Hubungkan ulang akun.';
        }

        if ((int) $e->getCode() === 403) {
            if ($this->isServiceDisabled($e)) {
                return 'Google Drive API belum diaktifkan di Google Cloud project. Buka Google Cloud Console → APIs & Services → Enable APIs → aktifkan "Google Drive API", tunggu 1-5 menit, lalu sinkronkan lagi.';
            }

            $reason = $this->errorReason($e);
            if ($reason === 'insufficientPermissions' || $reason === 'insufficientFilePermissions') {
                return 'Akun belum memberi izin Drive penuh. Klik Reconnect pada akun.';
            }

            return 'Google Drive menolak permintaan (403 ' . ($reason !== '' ? $reason : 'forbidden') . '). Periksa izin Drive akun atau kuota API.';
        }

        return 'Google Drive menolak permintaan: ' . $e->getMessage();
    }

    private function errorReason(GoogleServiceException $e): string
    {
        foreach ((array) $e->getErrors() as $error) {
            if (isset($error['reason']) && is_string($error['reason']) && $error['reason'] !== '') {
                return $error['reason'];
            }
        }

        return '';
    }

    private function isServiceDisabled(GoogleServiceException $e): bool
    {
        return $this->errorReason($e) === 'accessNotConfigured'
            || str_contains($e->getMessage(), 'has not been used in project')
            || str_contains($e->getMessage(), 'SERVICE_DISABLED');
    }

    private function toInt(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    /** @return array<string, mixed>|null */
    private function account(int $accountId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ga.*, oc.scope, oc.access_expires_at, oc.refresh_expires_at,
                    (oc.refresh_token_enc IS NOT NULL) AS has_refresh_token
             FROM google_accounts ga
             LEFT JOIN oauth_credentials oc ON oc.google_account_id = ga.id
             WHERE ga.id = ?
             LIMIT 1'
        );
        $stmt->execute([$accountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    private function accountForUser(int $userId, int $accountId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ga.*, oc.scope, oc.access_expires_at, oc.refresh_expires_at,
                    (oc.refresh_token_enc IS NOT NULL) AS has_refresh_token
             FROM google_accounts ga
             LEFT JOIN oauth_credentials oc ON oc.google_account_id = ga.id
             WHERE ga.user_id = ? AND ga.id = ?
             LIMIT 1'
        );
        $stmt->execute([$userId, $accountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** @return array{status: string, account_id: int, fetched: int, removed: int, message: string} */
    private function result(string $status, int $accountId, int $fetched, int $removed, string $message): array
    {
        return [
            'status' => $status,
            'account_id' => $accountId,
            'fetched' => $fetched,
            'removed' => $removed,
            'message' => $message,
        ];
    }
}
