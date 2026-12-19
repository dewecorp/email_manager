<?php

declare(strict_types=1);

namespace App\Services\Drive;

use App\Core\Database;
use App\Security\AuditLogger;
use App\Services\AccountService;
use App\Services\OAuth\OAuthException;
use PDO;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Psr7\Utils;
use App\Core\Logger;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Throwable;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\Permission;
use Google\Service\Exception as GoogleServiceException;

final class DriveService
{
    private const MAX_UPLOAD_BYTES = 50 * 1024 * 1024;

    public function __construct(
        private readonly AccountService $accounts,
        private readonly DriveServiceFactory $factory,
        private readonly DriveCache $cache,
        private readonly DriveSyncService $sync,
    ) {
    }

    /**
     * @return array{accounts: array<int, array<string, mixed>>, counts: array<string, int>}
     */
    public function overview(int $userId, array $accountIds = []): array
    {
        $totals = $this->cache->accountTotals($userId);
        $accounts = [];

        foreach ($this->accounts->listForUser($userId) as $account) {
            $accountId = (int) $account['id'];
            if ($accountIds !== [] && !in_array($accountId, $accountIds, true)) {
                continue;
            }

            $totalsRow = $totals[$accountId] ?? [];
            $accounts[] = [
                'id' => $accountId,
                'email' => (string) $account['email'],
                'nickname' => $account['nickname'],
                'display_name' => $account['display_name'],
                'avatar_url' => $account['avatar_url'],
                'connection_status' => (string) $account['connection_status'],
                'is_active' => (int) $account['is_active'] === 1,
                'drive_ready' => $this->sync->hasDriveScope($account['scope'] ?? null),
                'files' => (int) ($totalsRow['total'] ?? 0),
                'trash' => (int) ($totalsRow['trash'] ?? 0),
                'folders' => (int) ($totalsRow['folders'] ?? 0),
                'cached_bytes' => (int) ($totalsRow['bytes'] ?? 0),
                'limit_bytes' => $totalsRow['limit_bytes'] ?? null,
                'usage_bytes' => $totalsRow['usage_bytes'] ?? null,
                'usage_in_drive' => $totalsRow['usage_in_drive'] ?? null,
                'usage_in_trash' => $totalsRow['usage_in_trash'] ?? null,
                'quota_refreshed_at' => $totalsRow['quota_refreshed_at'] ?? null,
                'last_sync_at' => $totalsRow['last_sync_at'] ?? null,
                'last_error' => $totalsRow['last_error'] ?? null,
            ];
        }

        return [
            'accounts' => $accounts,
            'counts' => $this->cache->countsForUser($userId, ['account_ids' => $accountIds]),
        ];
    }

    /**
     * @param array{account_ids?: array<int, int>, view?: string, folder_id?: string, q?: string, page?: int, per_page?: int, sort?: string} $filters
     * @return array<string, mixed>
     */
    public function list(int $userId, array $filters): array
    {
        $folderId = (string) ($filters['folder_id'] ?? '');
        $accountIds = array_values(array_unique(array_filter(array_map('intval', (array) ($filters['account_ids'] ?? [])))));
        $accountId = $accountIds[0] ?? 0;

        if ($folderId !== '' && $accountId === 0) {
            $accountId = $this->cache->accountIdForFile($userId, $folderId) ?? 0;
        }

        if ($folderId !== '' && $accountId > 0) {
            $this->hydrateFolder($userId, $accountId, $folderId);
        }

        $result = $this->cache->listForUser($userId, $filters);
        $result['counts'] = $this->cache->countsForUser($userId, $filters);
        $result['breadcrumb'] = $folderId !== '' && $accountId > 0
            ? $this->cache->folderPath($userId, $accountId, $folderId)
            : [];

        return $result;
    }

    private const HYDRATE_TTL = 300;

    /**
     * Ambil isi folder langsung dari Drive saat folder dibuka.
     * Folder yang dibagikan orang lain tidak ikut terdaftar pada sync global,
     * jadi isinya di-hydrate per folder agar tidak tampil kosong.
     * Hasil hydrate di-cache sebentar (HYDRATE_TTL detik) agar tidak
     * memanggil Drive API setiap kali folder dibuka.
     */
    private function hydrateFolder(int $userId, int $accountId, string $folderId): void
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,200}$/', $folderId)) {
            return;
        }

        if ($this->cache->folderSyncedAt($accountId, $folderId) > time() - self::HYDRATE_TTL) {
            return;
        }

        try {
            $drive = $this->factory->forAccount($userId, $accountId);
        } catch (Throwable $e) {
            return;
        }

        $rootFolderId = $this->sync->rootFolderId($accountId);
        $pageToken = null;

        for ($page = 0; $page < 10; $page++) {
            try {
                $params = [
                    'q' => "'" . $folderId . "' in parents and trashed = false",
                    'pageSize' => 1000,
                    'fields' => 'nextPageToken,files(' . DriveFileMapper::FILE_FIELDS . ')',
                    'supportsAllDrives' => true,
                    'includeItemsFromAllDrives' => true,
                ];
                if ($pageToken !== null) {
                    $params['pageToken'] = $pageToken;
                }

                $list = $drive->files->listFiles($params);
            } catch (GoogleServiceException $e) {
                return;
            } catch (Throwable $e) {
                return;
            }

            foreach ($list->getFiles() ?? [] as $file) {
                $this->cache->upsert($accountId, DriveFileMapper::normalize($file, $rootFolderId));
            }

            $pageToken = $list->getNextPageToken();
            if ($pageToken === null || $pageToken === '') {
                break;
            }
        }

        $this->cache->markFolderSynced($accountId, $folderId);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $userId, int $accountId, string $fileId): array
    {
        $this->assertFileId($fileId);
        $this->account($userId, $accountId);
        $drive = $this->factory->forAccount($userId, $accountId);

        try {
            $file = $drive->files->get($fileId, [
                'fields' => DriveFileMapper::FILE_FIELDS . ',description,properties,capabilities',
                'supportsAllDrives' => true,
            ]);
        } catch (GoogleServiceException $e) {
            throw $this->mapGoogleException($e, 'File Drive tidak ditemukan.');
        }

        if (!$file instanceof DriveFile) {
            throw new DriveException('Respons Drive tidak valid.');
        }

        $normalized = DriveFileMapper::normalize($file, $this->sync->rootFolderId($accountId));
        $this->cache->upsert($accountId, $normalized);

        $permissions = [];
        foreach ($file->getPermissions() ?? [] as $permission) {
            $permissions[] = [
                'id' => (string) $permission->getId(),
                'type' => (string) $permission->getType(),
                'role' => (string) $permission->getRole(),
                'email' => $permission->getEmailAddress(),
                'domain' => $permission->getDomain(),
                'allow_file_discovery' => $permission->getAllowFileDiscovery(),
                'expiration_time' => $permission->getExpirationTime(),
            ];
        }

        $cached = $this->cache->find($accountId, $fileId);

        return array_merge($normalized, [
            'account_id' => $accountId,
            'description' => method_exists($file, 'getDescription') ? $file->getDescription() : null,
            'permissions' => $permissions,
            'is_starred' => $cached !== null ? (int) $cached['is_starred'] === 1 : $normalized['is_starred'],
            'is_public' => $normalized['is_public'] ?? ($cached !== null ? (int) $cached['is_public'] === 1 : false),
            'public_role' => $normalized['public_role'] ?? ($cached['public_role'] ?? null),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function createFolder(int $userId, int $accountId, string $parentId, string $name): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 250) {
            throw new DriveException('Nama folder wajib diisi (maks 250 karakter).', 422);
        }

        $this->account($userId, $accountId);
        $drive = $this->factory->forAccount($userId, $accountId);

        try {
            $folder = $drive->files->create(new DriveFile([
                'name' => $name,
                'mimeType' => DriveFileMapper::FOLDER_MIME,
                'parents' => [$parentId !== '' ? $parentId : 'root'],
            ]), [
                'fields' => DriveFileMapper::FILE_FIELDS,
                'supportsAllDrives' => true,
            ]);
        } catch (GoogleServiceException $e) {
            throw $this->mapGoogleException($e, 'Gagal membuat folder Drive.');
        }

        $normalized = DriveFileMapper::normalize($folder, $this->sync->rootFolderId($accountId));
        $this->cache->upsert($accountId, $normalized);

        return $normalized;
    }

    /**
     * @param array{name?: string, tmp_name?: string, size?: int, error?: int, type?: string} $upload
     * @return array<string, mixed>
     */
    public function upload(int $userId, int $accountId, string $parentId, array $upload): array
    {
        $this->account($userId, $accountId);

        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new DriveException($this->uploadErrorMessage($error), 422);
        }

        $name = trim((string) ($upload['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 400) {
            throw new DriveException('Nama file tidak valid.', 422);
        }

        $tmp = (string) ($upload['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new DriveException('File upload tidak ditemukan.', 422);
        }

        $size = (int) ($upload['size'] ?? filesize($tmp));
        if ($size <= 0) {
            throw new DriveException('File kosong tidak bisa diunggah.', 422);
        }
        if ($size > self::MAX_UPLOAD_BYTES) {
            throw new DriveException('Ukuran file maksimal 50 MB per file.', 422);
        }

        $content = (string) file_get_contents($tmp);
        $mime = $this->detectMime($tmp, $name);

        return $this->uploadContent($userId, $accountId, $parentId, $name, $mime, $content);
    }

    /**
     * @param array{account_id?: mixed, file_id?: mixed} $item
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function action(int $userId, int $accountId, string $fileId, string $action, array $payload): array
    {
        $this->assertFileId($fileId);
        $account = $this->account($userId, $accountId);
        $drive = $this->factory->forAccount($userId, $accountId);
        $fields = DriveFileMapper::FILE_FIELDS;

        try {
            switch ($action) {
                case 'trash':
                case 'untrash':
                    $file = $drive->files->update($fileId, new DriveFile([
                        'trashed' => $action === 'trash',
                    ]), ['fields' => $fields, 'supportsAllDrives' => true]);
                    break;

                case 'star':
                case 'unstar':
                    $file = $drive->files->update($fileId, new DriveFile([
                        'starred' => $action === 'star',
                    ]), ['fields' => $fields, 'supportsAllDrives' => true]);
                    break;

                case 'rename':
                    $name = trim((string) ($payload['name'] ?? ''));
                    if ($name === '' || mb_strlen($name) > 250) {
                        throw new DriveException('Nama baru wajib diisi (maks 250 karakter).', 422);
                    }
                    $file = $drive->files->update($fileId, new DriveFile([
                        'name' => $name,
                    ]), ['fields' => $fields, 'supportsAllDrives' => true]);
                    break;

                case 'move':
                    $target = trim((string) ($payload['parent_id'] ?? ''));
                    if ($target === '') {
                        throw new DriveException('Folder tujuan wajib diisi.', 422);
                    }
                    $current = $this->cache->find($accountId, $fileId);
                    $previous = $current['parent_id'] ?? null;
                    if ($previous === 'root') {
                        $previous = $this->sync->rootFolderId($accountId) ?? $previous;
                    }
                    $opts = [
                        'addParents' => $target,
                        'fields' => $fields,
                        'supportsAllDrives' => true,
                    ];
                    if (is_string($previous) && $previous !== '') {
                        $opts['removeParents'] = $previous;
                    }
                    $file = $drive->files->update($fileId, new DriveFile(), $opts);
                    break;

                case 'share':
                    $permissionId = null;
                    $existing = $drive->permissions->listPermissions($fileId, [
                        'fields' => 'permissions(id,type,role)',
                        'supportsAllDrives' => true,
                    ]);
                    foreach ($existing->getPermissions() ?? [] as $permission) {
                        if ($permission->getType() === 'anyone') {
                            $permissionId = (string) $permission->getId();
                            break;
                        }
                    }

                    if ($permissionId === null) {
                        $permission = $drive->permissions->create($fileId, new Permission([
                            'type' => 'anyone',
                            'role' => 'reader',
                            'allowFileDiscovery' => false,
                        ]), ['fields' => 'id', 'supportsAllDrives' => true]);
                        $permissionId = (string) $permission->getId();
                    }

                    $file = $drive->files->get($fileId, [
                        'fields' => 'id,name,webViewLink',
                        'supportsAllDrives' => true,
                    ]);
                    $this->cache->setPublic($accountId, $fileId, true, 'reader');
                    AuditLogger::log('drive.share', [
                        'account_id' => $accountId,
                        'permission_id' => $permissionId,
                    ], $userId, $accountId, 'drive_file', $fileId);

                    return [
                        'share_link' => $file->getWebViewLink(),
                        'permission_id' => $permissionId,
                        'is_public' => true,
                        'public_role' => 'reader',
                    ];

                case 'unshare':
                    $list = $drive->permissions->listPermissions($fileId, [
                        'fields' => 'permissions(id,type,role)',
                        'supportsAllDrives' => true,
                    ]);
                    $removed = 0;
                    foreach ($list->getPermissions() ?? [] as $permission) {
                        if ($permission->getType() === 'anyone') {
                            $drive->permissions->delete($fileId, (string) $permission->getId(), ['supportsAllDrives' => true]);
                            $removed++;
                        }
                    }
                    $this->cache->setPublic($accountId, $fileId, false);
                    AuditLogger::log('drive.unshare', [
                        'account_id' => $accountId,
                        'removed' => $removed,
                    ], $userId, $accountId, 'drive_file', $fileId);

                    return ['removed' => $removed, 'is_public' => false];

                case 'delete':
                    $drive->files->delete($fileId, ['supportsAllDrives' => true]);
                    $this->cache->delete($accountId, $fileId);
                    AuditLogger::log('drive.delete', ['account_id' => $accountId], $userId, $accountId, 'drive_file', $fileId);

                    return ['deleted' => true, 'file_id' => $fileId];

                default:
                    throw new DriveException('Aksi Drive tidak dikenal.', 422);
            }
        } catch (GoogleServiceException $e) {
            throw $this->mapGoogleException($e, 'Gagal menjalankan aksi Drive.');
        }

        if (!$file instanceof DriveFile) {
            throw new DriveException('Respons Drive tidak valid.');
        }

        $normalized = DriveFileMapper::normalize($file, $this->sync->rootFolderId($accountId));
        $this->cache->upsert($accountId, $normalized);
        AuditLogger::log('drive.' . $action, ['account_id' => $accountId], $userId, $accountId, 'drive_file', $fileId);

        return $normalized;
    }

    /**
     * @param array<int, array{account_id?: mixed, file_id?: mixed}> $items
     * @return array{action: string, processed: int, failed: int, skipped: int, errors: array<int, array<string, mixed>>}
     */
    public function bulk(int $userId, array $items, string $action): array
    {
        $allowed = ['trash', 'delete', 'untrash', 'star', 'unstar', 'share', 'unshare'];
        if (!in_array($action, $allowed, true)) {
            throw new DriveException('Aksi massal Drive tidak dikenal.', 422);
        }

        $requested = count($items);
        $items = array_slice($items, 0, 100);
        $processed = 0;
        $errors = [];

        foreach ($items as $item) {
            $accountId = (int) ($item['account_id'] ?? 0);
            $fileId = trim((string) ($item['file_id'] ?? ''));

            try {
                $this->action($userId, $accountId, $fileId, $action, []);
                $processed++;
            } catch (DriveException $e) {
                $errors[] = [
                    'account_id' => $accountId,
                    'file_id' => $fileId,
                    'message' => $e->getMessage(),
                ];
            } catch (Throwable $e) {
                $errors[] = [
                    'account_id' => $accountId,
                    'file_id' => $fileId,
                    'message' => 'Gagal memproses file.',
                ];
            }
        }

        return [
            'action' => $action,
            'processed' => $processed,
            'failed' => count($errors),
            'skipped' => max(0, $requested - count($items)),
            'errors' => array_slice($errors, 0, 20),
        ];
    }

    /**
     * @return array{filename: string, mime_type: string, size: ?int, is_export: bool, stream: callable}
     */
    public function download(int $userId, int $accountId, string $fileId, bool $inline): array
    {
        $this->assertFileId($fileId);
        $this->account($userId, $accountId);

        try {
            return $this->downloadInternal($userId, $accountId, $fileId, $inline);
        } catch (DriveException|OAuthException $e) {
            throw $e;
        } catch (Throwable $e) {
            Logger::error('Drive download exception', [
                'account_id' => $accountId,
                'file_id' => substr($fileId, 0, 80),
                'error' => $e->getMessage(),
                'type' => get_class($e),
            ]);
            throw new DriveException('Gagal mengambil isi file dari Google Drive. Coba hubungkan ulang akun lalu ulangi.', 502);
        }
    }

    /** @return array{filename: string, mime_type: string, size: ?int, is_export: bool, stream: callable} */
    private function downloadInternal(int $userId, int $accountId, string $fileId, bool $inline): array
    {
        $cached = $this->cache->find($accountId, $fileId);
        $meta = $cached;
        $drive = $this->factory->forAccount($userId, $accountId);

        if ($meta === null) {
            try {
                $file = $drive->files->get($fileId, [
                    'fields' => DriveFileMapper::FILE_FIELDS,
                    'supportsAllDrives' => true,
                ]);
            } catch (GoogleServiceException $e) {
                throw $this->mapGoogleException($e, 'File Drive tidak ditemukan.');
            }

            if (!$file instanceof DriveFile) {
                throw new DriveException('Respons Drive tidak valid.');
            }

            $this->cache->upsert($accountId, DriveFileMapper::normalize($file, $this->sync->rootFolderId($accountId)));
            $meta = $this->cache->find($accountId, $fileId);
        }

        if ($meta === null) {
            throw new DriveException('Metadata file tidak tersedia.', 404);
        }

        $isFolder = (int) $meta['is_folder'] === 1;
        $mime = (string) $meta['mime_type'];
        $name = (string) $meta['name'];

        if ($isFolder) {
            throw new DriveException('Folder tidak bisa diunduh langsung.', 422);
        }

        if (DriveFileMapper::isGoogleNative($mime)) {
            $exportMime = DriveFileMapper::exportMime($mime, $inline);
            $response = $drive->files->export($fileId, $exportMime, ['alt' => 'media']);
            $body = $this->responseBody($response);
            $filename = $this->withExtension($name, DriveFileMapper::exportExtension($exportMime));

            return [
                'filename' => $filename,
                'mime_type' => $exportMime,
                'size' => null,
                'is_export' => true,
                'stream' => static function () use ($body): void {
                    self::clearOutputBuffers();
                    while (!$body->eof()) {
                        echo $body->read(262144);
                        self::flushOutput();
                    }
                },
            ];
        }

        $client = $this->factory->client($userId, $accountId);
        $accessToken = $client->getAccessToken();
        $token = is_array($accessToken) ? (string) ($accessToken['access_token'] ?? '') : '';
        if ($token === '') {
            throw new DriveException('Access token Drive tidak tersedia. Hubungkan ulang akun.', 401, true);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'emdrive_');
        if ($tmp === false) {
            throw new DriveException('Tidak dapat menyiapkan penyimpanan sementara.', 500);
        }

        try {
            $http = new HttpClient(['timeout' => 600, 'http_errors' => false]);
            $response = $http->get(
                'https://www.googleapis.com/drive/v3/files/' . rawurlencode($fileId),
                [
                    'sink' => $tmp,
                    'query' => ['alt' => 'media', 'supportsAllDrives' => 'true'],
                    'headers' => [
                        'Authorization' => 'Bearer ' . $token,
                        'Accept-Encoding' => 'identity',
                    ],
                ]
            );

            $status = $response->getStatusCode();
            if ($status >= 400) {
                if ($status === 401) {
                    throw new DriveException('Token Google tidak valid. Hubungkan ulang akun.', 401, true);
                }
                if ($status === 403) {
                    throw new DriveException('Akun belum memberi izin Drive penuh. Klik Reconnect pada akun.', 403, true);
                }
                throw new DriveException('Google Drive menolak unduhan (HTTP ' . $status . ').', 502);
            }

            $responseMime = trim(explode(';', $response->getHeaderLine('Content-Type'))[0]);
            if ($responseMime !== '' && $responseMime !== 'application/octet-stream') {
                $mime = $responseMime;
            }

            $actualSize = @filesize($tmp);

            return [
                'filename' => $name,
                'mime_type' => $mime,
                'size' => $actualSize !== false && $actualSize > 0 ? (int) $actualSize : null,
                'is_export' => false,
                'stream' => static function () use ($tmp): void {
                    self::clearOutputBuffers();
                    $handle = @fopen($tmp, 'rb');
                    if ($handle !== false) {
                        while (!feof($handle)) {
                            $chunk = fread($handle, 131072);
                            if ($chunk === false || $chunk === '') {
                                break;
                            }
                            echo $chunk;
                            self::flushOutput();
                        }
                        fclose($handle);
                    }
                    @unlink($tmp);
                },
            ];
        } catch (Throwable $e) {
            @unlink($tmp);
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function copy(int $userId, int $sourceAccountId, string $fileId, int $targetAccountId, string $targetParentId): array
    {
        $this->assertFileId($fileId);
        $this->account($userId, $sourceAccountId);
        $this->account($userId, $targetAccountId);

        if ($sourceAccountId === $targetAccountId) {
            throw new DriveException('Pilih akun tujuan yang berbeda.', 422);
        }

        $meta = $this->cache->find($sourceAccountId, $fileId);
        if ($meta !== null && (int) $meta['is_folder'] === 1) {
            throw new DriveException('Copy folder antar akun belum didukung. Copy file saja.', 422);
        }

        if ($meta !== null && $meta['size'] !== null && (int) $meta['size'] > self::MAX_UPLOAD_BYTES) {
            throw new DriveException('File lebih dari 50 MB, copy antar akun dibatalkan.', 422);
        }

        $source = $this->readContent($userId, $sourceAccountId, $fileId);

        if (strlen($source['content']) > self::MAX_UPLOAD_BYTES) {
            throw new DriveException('File lebih dari 50 MB, copy antar akun dibatalkan.', 422);
        }

        return $this->uploadContent(
            $userId,
            $targetAccountId,
            $targetParentId,
            $source['filename'],
            $source['mime_type'],
            $source['content'],
        );
    }

    /**
     * Ambil isi file ke memori untuk copy antar akun (tanpa streaming ke output).
     *
     * @return array{filename: string, mime_type: string, content: string}
     */
    private function readContent(int $userId, int $accountId, string $fileId): array
    {
        $this->assertFileId($fileId);
        $this->account($userId, $accountId);

        $drive = $this->factory->forAccount($userId, $accountId);
        $meta = $this->cache->find($accountId, $fileId);

        if ($meta === null) {
            try {
                $file = $drive->files->get($fileId, [
                    'fields' => DriveFileMapper::FILE_FIELDS,
                    'supportsAllDrives' => true,
                ]);
            } catch (GoogleServiceException $e) {
                throw $this->mapGoogleException($e, 'File Drive tidak ditemukan.');
            }

            if (!$file instanceof DriveFile) {
                throw new DriveException('Respons Drive tidak valid.');
            }

            $this->cache->upsert($accountId, DriveFileMapper::normalize($file, $this->sync->rootFolderId($accountId)));
            $meta = $this->cache->find($accountId, $fileId);
        }

        if ($meta === null) {
            throw new DriveException('Metadata file tidak tersedia.', 404);
        }

        $mime = (string) $meta['mime_type'];
        $name = (string) $meta['name'];

        if ((int) $meta['is_folder'] === 1) {
            throw new DriveException('Folder tidak bisa diunduh langsung.', 422);
        }

        if (DriveFileMapper::isGoogleNative($mime)) {
            $exportMime = DriveFileMapper::exportMime($mime, false);

            try {
                $response = $drive->files->export($fileId, $exportMime, ['alt' => 'media']);
            } catch (GoogleServiceException $e) {
                throw $this->mapGoogleException($e, 'Gagal mengekspor file Google Drive.');
            }

            $content = (string) $this->responseBody($response)->getContents();

            return [
                'filename' => $this->withExtension($name, DriveFileMapper::exportExtension($exportMime)),
                'mime_type' => $exportMime,
                'content' => $content,
            ];
        }

        $client = $this->factory->client($userId, $accountId);
        $accessToken = $client->getAccessToken();
        $token = is_array($accessToken) ? (string) ($accessToken['access_token'] ?? '') : '';
        if ($token === '') {
            throw new DriveException('Access token Drive tidak tersedia. Hubungkan ulang akun.', 401, true);
        }

        $http = new HttpClient(['timeout' => 600, 'http_errors' => false]);
        $response = $http->get(
            'https://www.googleapis.com/drive/v3/files/' . rawurlencode($fileId),
            [
                'query' => ['alt' => 'media', 'supportsAllDrives' => 'true'],
                'headers' => ['Authorization' => 'Bearer ' . $token],
            ]
        );

        $status = $response->getStatusCode();
        if ($status >= 400) {
            if ($status === 401) {
                throw new DriveException('Token Google tidak valid. Hubungkan ulang akun.', 401, true);
            }
            if ($status === 403) {
                throw new DriveException('Akun belum memberi izin Drive penuh. Klik Reconnect pada akun.', 403, true);
            }
            throw new DriveException('Google Drive menolak unduhan (HTTP ' . $status . ').', 502);
        }

        return [
            'filename' => $name,
            'mime_type' => $mime,
            'content' => (string) $response->getBody(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function quota(int $userId, int $accountId): array
    {
        $account = $this->account($userId, $accountId);

        $this->sync->refreshQuotaForAccount($account);

        $stmt = Database::connection()->prepare(
            'SELECT * FROM drive_quota WHERE google_account_id = ? LIMIT 1'
        );
        $stmt->execute([$accountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'account_id' => $accountId,
            'limit_bytes' => isset($row['limit_bytes']) ? (int) $row['limit_bytes'] : null,
            'usage_bytes' => isset($row['usage_bytes']) ? (int) $row['usage_bytes'] : null,
            'usage_in_drive' => isset($row['usage_in_drive']) ? (int) $row['usage_in_drive'] : null,
            'usage_in_trash' => isset($row['usage_in_trash']) ? (int) $row['usage_in_trash'] : null,
            'refreshed_at' => $row['refreshed_at'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadContent(
        int $userId,
        int $accountId,
        string $parentId,
        string $name,
        string $mime,
        string $content,
    ): array {
        $drive = $this->factory->forAccount($userId, $accountId);
        $size = strlen($content);

        if ($size > self::MAX_UPLOAD_BYTES) {
            throw new DriveException('Ukuran file maksimal 50 MB per file.', 422);
        }

        try {
            $created = $drive->files->create(new DriveFile([
                'name' => $name,
                'mimeType' => $mime,
                'parents' => [$parentId !== '' ? $parentId : 'root'],
            ]), [
                'data' => $content,
                'mimeType' => $mime,
                'uploadType' => $size > 4 * 1024 * 1024 ? 'resumable' : 'multipart',
                'fields' => DriveFileMapper::FILE_FIELDS,
                'supportsAllDrives' => true,
            ]);
        } catch (GoogleServiceException $e) {
            throw $this->mapGoogleException($e, 'Gagal mengunggah file ke Drive.');
        }

        if (!$created instanceof DriveFile) {
            throw new DriveException('Respons unggah Drive tidak valid.');
        }

        $normalized = DriveFileMapper::normalize($created, $this->sync->rootFolderId($accountId));
        $this->cache->upsert($accountId, $normalized);
        AuditLogger::log('drive.upload', [
            'account_id' => $accountId,
            'parent_id' => $parentId,
            'size' => $size,
        ], $userId, $accountId, 'drive_file', (string) $created->getId());

        return $normalized;
    }

    /** @return array<string, mixed> */
    private function account(int $userId, int $accountId): array
    {
        $account = $this->accounts->findForUser($userId, $accountId);

        if ($account === null) {
            throw new DriveException('Akun tidak ditemukan.', 404);
        }

        if ($account['connection_status'] !== 'connected') {
            throw new DriveException('Akun belum terhubung. Hubungkan ulang akun.', 409, true);
        }

        $scope = $account['scope'] ?? null;
        if (is_string($scope) && trim($scope) !== '' && !$this->sync->hasDriveScope($scope)) {
            throw new DriveException(
                'Akun ini belum memberi izin Google Drive. Buka Authentication Manager, klik Reconnect, lalu setujui akses Drive.',
                403,
                true,
            );
        }

        return $account;
    }

    private function assertFileId(string $fileId): void
    {
        if (!preg_match('/^[A-Za-z0-9_-]{8,200}$/', $fileId)) {
            throw new DriveException('ID file Drive tidak valid.', 422);
        }
    }

    private function mapGoogleException(GoogleServiceException $e, string $fallback): DriveException
    {
        $code = (int) $e->getCode();

        if ($code === 401) {
            return new DriveException('Token Google tidak valid. Hubungkan ulang akun.', 401, true);
        }

        if ($code === 403) {
            $reason = '';
            foreach ((array) $e->getErrors() as $error) {
                if (isset($error['reason'])) {
                    $reason = (string) $error['reason'];
                    break;
                }
            }

            if ($reason === 'accessNotConfigured' || str_contains($e->getMessage(), 'has not been used in project')) {
                return new DriveException(
                    'Google Drive API belum diaktifkan di Google Cloud project. Aktifkan "Google Drive API" di Google Cloud Console, tunggu 1-5 menit, lalu coba lagi.',
                    403,
                );
            }

            if (str_contains($reason, 'insufficient') || str_contains($reason, 'permission')) {
                return new DriveException(
                    'Izin Drive kurang. Reconnect akun dan setujui akses Google Drive penuh.',
                    403,
                    true,
                );
            }

            return new DriveException('Google Drive menolak permintaan: ' . $e->getMessage(), 403);
        }

        if ($code === 404) {
            return new DriveException('File atau folder Drive tidak ditemukan.', 404);
        }

        if ($code === 429) {
            return new DriveException('Kuota Google Drive API terlampaui. Coba lagi nanti.', 429);
        }

        return new DriveException($fallback, 502);
    }

    private function detectMime(string $path, string $name): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = finfo_file($finfo, $path);
                finfo_close($finfo);
                if (is_string($mime) && $mime !== '') {
                    return $mime;
                }
            }
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            'txt', 'md' => 'text/plain',
            'csv' => 'text/csv',
            'json' => 'application/json',
            'zip' => 'application/zip',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            default => 'application/octet-stream',
        };
    }

    private function withExtension(string $name, string $extension): string
    {
        if (str_contains($name, '.')) {
            return $name;
        }

        return $name === '' ? 'drive-export.' . $extension : $name . '.' . $extension;
    }

    private static function clearOutputBuffers(): void
    {
        $guard = 0;
        while (ob_get_level() > 0 && $guard < 32) {
            if (!@ob_end_clean()) {
                break;
            }
            $guard++;
        }
    }

    private static function flushOutput(): void
    {
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    }

    private function responseBody(mixed $response): StreamInterface
    {
        if ($response instanceof ResponseInterface) {
            return $response->getBody();
        }

        // Google API client returns raw string for files.export(..., alt=media).
        if (is_string($response)) {
            return Utils::streamFor($response);
        }

        if (is_resource($response)) {
            return Utils::streamFor($response);
        }

        if ($response instanceof StreamInterface) {
            return $response;
        }

        throw new DriveException('Respons unduhan Drive tidak valid.');
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas server.',
            UPLOAD_ERR_PARTIAL => 'Upload terputus. Coba lagi.',
            UPLOAD_ERR_NO_FILE => 'Pilih file terlebih dahulu.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server tidak bisa menyimpan file sementara.',
            default => 'Upload gagal (kode ' . $error . ').',
        };
    }
}
