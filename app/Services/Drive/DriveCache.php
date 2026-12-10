<?php

declare(strict_types=1);

namespace App\Services\Drive;

use App\Core\Database;
use PDO;

final class DriveCache
{
    public const FOLDER_MIME = 'application/vnd.google-apps.folder';

    /**
     * @param array<string, mixed> $file Normalized file metadata.
     */
    public function upsert(int $accountId, array $file): void
    {
        $fileId = trim((string) ($file['file_id'] ?? $file['id'] ?? ''));
        if ($fileId === '') {
            return;
        }

        $mimeType = (string) ($file['mime_type'] ?? 'application/octet-stream');
        $parents = $file['parents'] ?? [];
        $parentId = $file['parent_id'] ?? (is_array($parents) && $parents !== [] ? $parents[0] : null);
        $parentId = $parentId !== null && $parentId !== '' ? (string) $parentId : null;

        Database::connection()->prepare(
            'INSERT INTO drive_files
                (google_account_id, file_id, parent_id, name, mime_type, size, is_folder, is_trashed,
                 is_starred, is_shared, is_public, public_role, shared_with_me, owner_email, modified_time, created_time,
                 web_view_link, icon_link, thumbnail_link, mime_shortcut, cached_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                parent_id = VALUES(parent_id), name = VALUES(name), mime_type = VALUES(mime_type),
                size = VALUES(size), is_folder = VALUES(is_folder), is_trashed = VALUES(is_trashed),
                is_starred = VALUES(is_starred), is_shared = VALUES(is_shared),
                is_public = COALESCE(VALUES(is_public), is_public),
                public_role = COALESCE(VALUES(public_role), public_role),
                shared_with_me = VALUES(shared_with_me), owner_email = VALUES(owner_email),
                modified_time = VALUES(modified_time), created_time = VALUES(created_time),
                web_view_link = VALUES(web_view_link), icon_link = VALUES(icon_link),
                thumbnail_link = VALUES(thumbnail_link), mime_shortcut = VALUES(mime_shortcut),
                cached_at = NOW()'
        )->execute([
            $accountId,
            $fileId,
            $parentId,
            mb_substr((string) ($file['name'] ?? ''), 0, 400),
            mb_substr($mimeType, 0, 160),
            isset($file['size']) && $file['size'] !== null ? (int) $file['size'] : null,
            $mimeType === self::FOLDER_MIME ? 1 : 0,
            !empty($file['is_trashed']) || !empty($file['trashed']) ? 1 : 0,
            !empty($file['is_starred']) || !empty($file['starred']) ? 1 : 0,
            !empty($file['is_shared']) || !empty($file['shared']) ? 1 : 0,
            isset($file['is_public']) ? (int) (bool) $file['is_public'] : null,
            isset($file['public_role']) && is_string($file['public_role']) ? mb_substr($file['public_role'], 0, 20) : null,
            !empty($file['shared_with_me']) || (isset($file['owned_by_me']) && $file['owned_by_me'] === false) ? 1 : 0,
            isset($file['owner_email']) ? mb_substr((string) $file['owner_email'], 0, 254) : null,
            self::time($file['modified_time'] ?? null),
            self::time($file['created_time'] ?? null),
            self::link($file['web_view_link'] ?? null),
            self::link($file['icon_link'] ?? null),
            self::link($file['thumbnail_link'] ?? null),
            isset($file['mime_shortcut']) ? mb_substr((string) $file['mime_shortcut'], 0, 160) : null,
        ]);
    }

    /**
     * Waktu hydrate isi folder terakhir (0 bila belum pernah).
     */
    public function folderSyncedAt(int $accountId, string $folderId): int
    {
        $statement = Database::connection()->prepare(
            'SELECT UNIX_TIMESTAMP(synced_at) FROM drive_folder_sync
             WHERE google_account_id = ? AND folder_id = ?'
        );
        $statement->execute([$accountId, $folderId]);

        return (int) $statement->fetchColumn();
    }

    public function markFolderSynced(int $accountId, string $folderId): void
    {
        Database::connection()->prepare(
            'INSERT INTO drive_folder_sync (google_account_id, folder_id, synced_at)
             VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE synced_at = NOW()'
        )->execute([$accountId, $folderId]);
    }

    public function setPublic(int $accountId, string $fileId, bool $isPublic, ?string $role = null): void
    {
        Database::connection()->prepare(
            'UPDATE drive_files SET is_public = ?, public_role = ?, cached_at = NOW()
             WHERE google_account_id = ? AND file_id = ?'
        )->execute([$isPublic ? 1 : 0, $isPublic ? ($role ?? 'reader') : null, $accountId, $fileId]);
    }

    public function delete(int $accountId, string $fileId): void
    {
        Database::connection()
            ->prepare('DELETE FROM drive_files WHERE google_account_id = ? AND file_id = ?')
            ->execute([$accountId, $fileId]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $accountId, string $fileId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM drive_files WHERE google_account_id = ? AND file_id = ? LIMIT 1'
        );
        $stmt->execute([$accountId, $fileId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function markStaleBefore(int $accountId, string $startedAt): int
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM drive_files WHERE google_account_id = ? AND cached_at < ?'
        );
        $stmt->execute([$accountId, $startedAt]);

        return $stmt->rowCount();
    }

    public function purgeAccount(int $accountId): void
    {
        Database::connection()->prepare('DELETE FROM drive_files WHERE google_account_id = ?')->execute([$accountId]);
    }

    public function accountIdForFile(int $userId, string $fileId): ?int
    {
        $stmt = Database::connection()->prepare(
            'SELECT df.google_account_id FROM drive_files df
             INNER JOIN google_accounts ga ON ga.id = df.google_account_id
             WHERE ga.user_id = ? AND df.file_id = ?
             LIMIT 1'
        );
        $stmt->execute([$userId, $fileId]);
        $value = $stmt->fetchColumn();

        return $value !== false && $value !== null ? (int) $value : null;
    }

    /**
     * @param array{account_ids?: array<int, int>, view?: string, folder_id?: string, q?: string, page?: int, per_page?: int, sort?: string} $filters
     * @return array<string, mixed>
     */
    public function listForUser(int $userId, array $filters): array
    {
        $perPage = min(200, max(1, (int) ($filters['per_page'] ?? 50)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $offset = ($page - 1) * $perPage;

        [$where, $params] = $this->whereForUser($userId, $filters);
        $whereSql = implode(' AND ', $where);

        $countStmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM drive_files df
             INNER JOIN google_accounts ga ON ga.id = df.google_account_id
             WHERE ' . $whereSql
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $order = $this->orderBy((string) ($filters['sort'] ?? 'default'), (string) ($filters['view'] ?? 'root'));

        $stmt = Database::connection()->prepare(
            'SELECT df.file_id, df.parent_id, df.name, df.mime_type, df.size, df.is_folder, df.is_trashed,
                    df.is_starred, df.is_shared, df.is_public, df.public_role, df.shared_with_me, df.owner_email,
                    df.modified_time, df.created_time, df.web_view_link, df.icon_link, df.thumbnail_link,
                    df.mime_shortcut, df.google_account_id, ga.email AS account_email,
                    ga.nickname AS account_nickname, ga.display_name AS account_display_name
             FROM drive_files df
             INNER JOIN google_accounts ga ON ga.id = df.google_account_id
             WHERE ' . $whereSql . '
             ORDER BY ' . $order . '
             LIMIT ' . $perPage . ' OFFSET ' . $offset
        );
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'items' => array_map([self::class, 'present'], $items),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => $total === 0 ? 0 : (int) ceil($total / $perPage),
        ];
    }

    /**
     * @param array{account_ids?: array<int, int>} $filters
     * @return array<string, int>
     */
    public function countsForUser(int $userId, array $filters = []): array
    {
        [$accountWhere, $params] = $this->accountFilter($userId, $filters);

        $stmt = Database::connection()->prepare(
            'SELECT
                COUNT(*) AS total,
                COALESCE(SUM(df.is_folder = 1), 0) AS folders,
                COALESCE(SUM(df.is_folder = 0), 0) AS files,
                COALESCE(SUM(df.is_trashed = 0), 0) AS all_items,
                COALESCE(SUM(df.is_trashed = 1), 0) AS trash,
                COALESCE(SUM(df.shared_with_me = 1 AND df.is_trashed = 0 AND (df.parent_id IS NULL OR df.parent_id = "root")), 0) AS shared,
                COALESCE(SUM(df.is_starred = 1 AND df.is_trashed = 0), 0) AS starred,
                COALESCE(SUM(df.parent_id = "root" AND df.is_trashed = 0), 0) AS root_items,
                COALESCE(SUM(CASE WHEN df.is_trashed = 0 THEN df.size ELSE 0 END), 0) AS bytes
             FROM drive_files df
             INNER JOIN google_accounts ga ON ga.id = df.google_account_id
             WHERE ' . $accountWhere
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'folders' => (int) ($row['folders'] ?? 0),
            'files' => (int) ($row['files'] ?? 0),
            'all' => (int) ($row['all_items'] ?? 0),
            'trash' => (int) ($row['trash'] ?? 0),
            'shared' => (int) ($row['shared'] ?? 0),
            'starred' => (int) ($row['starred'] ?? 0),
            'root' => (int) ($row['root_items'] ?? 0),
            'bytes' => (int) ($row['bytes'] ?? 0),
        ];
    }

    /**
     * Ringkasan per akun: jumlah file, sampah, dan kuota.
     *
     * @return array<int, array<string, int|string|null>>
     */
    public function accountTotals(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ga.id AS account_id,
                    COALESCE(SUM(df.is_trashed = 0), 0) AS total,
                    COALESCE(SUM(df.is_trashed = 1), 0) AS trash,
                    COALESCE(SUM(df.is_folder = 1 AND df.is_trashed = 0), 0) AS folders,
                    COALESCE(SUM(CASE WHEN df.is_trashed = 0 THEN df.size ELSE 0 END), 0) AS bytes,
                    dq.limit_bytes, dq.usage_bytes, dq.usage_in_drive, dq.usage_in_trash, dq.refreshed_at,
                    ds.last_sync_at, ds.files_cached, ds.last_error
             FROM google_accounts ga
             LEFT JOIN drive_files df ON df.google_account_id = ga.id
             LEFT JOIN drive_quota dq ON dq.google_account_id = ga.id
             LEFT JOIN drive_sync_state ds ON ds.google_account_id = ga.id
             WHERE ga.user_id = ?
             GROUP BY ga.id, dq.limit_bytes, dq.usage_bytes, dq.usage_in_drive, dq.usage_in_trash,
                      dq.refreshed_at, ds.last_sync_at, ds.files_cached, ds.last_error'
        );
        $stmt->execute([$userId]);

        $totals = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $totals[(int) $row['account_id']] = [
                'total' => (int) $row['total'],
                'trash' => (int) $row['trash'],
                'folders' => (int) $row['folders'],
                'bytes' => (int) $row['bytes'],
                'limit_bytes' => $row['limit_bytes'] !== null ? (int) $row['limit_bytes'] : null,
                'usage_bytes' => $row['usage_bytes'] !== null ? (int) $row['usage_bytes'] : null,
                'usage_in_drive' => $row['usage_in_drive'] !== null ? (int) $row['usage_in_drive'] : null,
                'usage_in_trash' => $row['usage_in_trash'] !== null ? (int) $row['usage_in_trash'] : null,
                'quota_refreshed_at' => $row['refreshed_at'],
                'last_sync_at' => $row['last_sync_at'],
                'files_cached' => (int) $row['files_cached'],
                'last_error' => $row['last_error'],
            ];
        }

        return $totals;
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public function folderPath(int $userId, int $accountId, string $folderId): array
    {
        $path = [];
        $current = $folderId === '' ? 'root' : $folderId;
        $guard = 0;

        while ($current !== '' && $current !== 'root' && $guard < 15) {
            $stmt = Database::connection()->prepare(
                'SELECT file_id, name, parent_id FROM drive_files
                 WHERE google_account_id = ? AND file_id = ? AND is_trashed = 0
                 LIMIT 1'
            );
            $stmt->execute([$accountId, $current]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                break;
            }

            array_unshift($path, ['id' => (string) $row['file_id'], 'name' => (string) $row['name']]);
            $current = (string) ($row['parent_id'] ?? 'root');
            $guard++;
        }

        return $path;
    }

    /** @param array<string, mixed> $row */
    private static function present(array $row): array
    {
        return [
            'file_id' => (string) $row['file_id'],
            'parent_id' => $row['parent_id'] !== null ? (string) $row['parent_id'] : null,
            'name' => (string) $row['name'],
            'mime_type' => (string) $row['mime_type'],
            'size' => $row['size'] !== null ? (int) $row['size'] : null,
            'is_folder' => (int) $row['is_folder'] === 1,
            'is_trashed' => (int) $row['is_trashed'] === 1,
            'is_starred' => (int) $row['is_starred'] === 1,
            'is_shared' => (int) $row['is_shared'] === 1,
            'is_public' => (int) ($row['is_public'] ?? 0) === 1,
            'public_role' => $row['public_role'] ?? null,
            'shared_with_me' => (int) $row['shared_with_me'] === 1,
            'owner_email' => $row['owner_email'],
            'modified_time' => $row['modified_time'],
            'created_time' => $row['created_time'],
            'web_view_link' => $row['web_view_link'],
            'icon_link' => $row['icon_link'],
            'thumbnail_link' => $row['thumbnail_link'],
            'mime_shortcut' => $row['mime_shortcut'],
            'account_id' => (int) $row['google_account_id'],
            'account_email' => (string) $row['account_email'],
            'account_nickname' => $row['account_nickname'],
            'account_display_name' => $row['account_display_name'],
        ];
    }

    /**
     * @param array{account_ids?: array<int, int>, view?: string, folder_id?: string, q?: string} $filters
     * @return array{0: array<int, string>, 1: array<int, int|string>}
     */
    private function whereForUser(int $userId, array $filters): array
    {
        [$accountWhere, $params] = $this->accountFilter($userId, $filters);
        $where = [$accountWhere];

        $view = (string) ($filters['view'] ?? 'root');
        $q = trim(mb_substr((string) ($filters['q'] ?? ''), 0, 200));

        if ($q !== '') {
            $where[] = "df.name LIKE ? ESCAPE '\\\\'";
            $params[] = '%' . addcslashes($q, '%_\\') . '%';
            if ($view === 'trash') {
                $where[] = 'df.is_trashed = 1';
            } else {
                $where[] = 'df.is_trashed = 0';
            }
        } elseif ($view === 'trash') {
            $where[] = 'df.is_trashed = 1';
        } elseif ($view === 'shared') {
            $where[] = 'df.shared_with_me = 1 AND df.is_trashed = 0 AND (df.parent_id IS NULL OR df.parent_id = "root")';
        } elseif ($view === 'starred') {
            $where[] = 'df.is_starred = 1 AND df.is_trashed = 0';
        } elseif ($view === 'recent') {
            $where[] = 'df.is_trashed = 0';
        } elseif ($view === 'folder') {
            $where[] = 'df.parent_id = ? AND df.is_trashed = 0';
            $params[] = (string) ($filters['folder_id'] ?? 'root');
        } elseif ($view === 'all') {
            $where[] = 'df.is_trashed = 0';
        } else {
            $where[] = 'df.parent_id = "root" AND df.is_trashed = 0';
        }

        return [$where, $params];
    }

    /**
     * @param array{account_ids?: array<int, int>} $filters
     * @return array{0: string, 1: array<int, int|string>}
     */
    private function accountFilter(int $userId, array $filters): array
    {
        $where = 'ga.user_id = ?';
        $params = [$userId];

        $accountIds = array_values(array_unique(array_filter(array_map('intval', (array) ($filters['account_ids'] ?? [])))));
        if ($accountIds !== []) {
            $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
            $where .= ' AND df.google_account_id IN (' . $placeholders . ')';
            foreach ($accountIds as $id) {
                $params[] = $id;
            }
        }

        return [$where, $params];
    }

    private function orderBy(string $sort, string $view): string
    {
        return match ($sort) {
            'name' => 'df.is_folder DESC, df.name ASC',
            'size' => 'df.is_folder DESC, df.size DESC, df.name ASC',
            'modified' => 'df.modified_time DESC, df.name ASC',
            default => $view === 'recent'
                ? 'df.modified_time DESC, df.name ASC'
                : ($view === 'trash' ? 'df.modified_time DESC, df.name ASC' : 'df.is_folder DESC, df.name ASC'),
        };
    }

    private static function time(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }

        return gmdate('Y-m-d H:i:s', $ts);
    }

    private static function link(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        return mb_substr($value, 0, 1000);
    }
}
