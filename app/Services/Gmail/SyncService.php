<?php

declare(strict_types=1);

namespace App\Services\Gmail;

use App\Core\Database;
use App\Core\Logger;
use App\Services\OAuth\OAuthException;
use App\Services\Gmail\NotificationService;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Gmail;
use Google\Service\Gmail\Message;
use PDO;
use Throwable;

final class SyncService
{
    private const INITIAL_MESSAGE_LIMIT = 800;
    private const BACKFILL_MESSAGE_LIMIT = 600;
    private const BATCH_SIZE = 40;
    private const SYNC_INTERVAL_MINUTES = 5;
    private const HISTORY_PAGE_LIMIT = 30;

    /** Riwayat sinkronisasi lebih lama dari ini dihapus otomatis. */
    private const HISTORY_TTL_HOURS = 24;

    public function __construct(
        private readonly GmailServiceFactory $gmailFactory,
        private readonly MessageCache $cache,
    ) {
    }

    /**
     * @return array{status: string, account_id: int, fetched: int, deleted: int, message: string}
     */
    public function syncAccount(int $accountId, string $type = 'manual'): array
    {
        $account = $this->account($accountId);
        if ($account === null) {
            return ['status' => 'skipped', 'account_id' => $accountId, 'fetched' => 0, 'deleted' => 0, 'message' => 'Akun tidak ditemukan.'];
        }

        $lockName = 'em_sync_' . $accountId;
        $lock = Database::connection()->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            return ['status' => 'skipped', 'account_id' => $accountId, 'fetched' => 0, 'deleted' => 0, 'message' => 'Sinkronisasi akun ini sedang berjalan.'];
        }

        $startedAt = microtime(true);
        $historyId = $this->startHistory($accountId, (int) $account['user_id'], $type);
        $fetched = 0;
        $deleted = 0;
        $initial = false;

        try {
            $gmail = $this->gmailFactory->forAccount((int) $account['user_id'], $accountId);

            $lastHistoryId = $account['last_history_id'] !== null ? (int) $account['last_history_id'] : null;

            if ($lastHistoryId === null) {
                [$newHistoryId, $fetched] = $this->initialSync($gmail, $accountId, (int) $account['user_id']);
                $initial = true;
            } else {
                try {
                    [$newHistoryId, $fetched, $deleted] = $this->incrementalSync($gmail, $accountId, (int) $account['user_id'], $lastHistoryId);
                } catch (GoogleServiceException $e) {
                    if ((int) $e->getCode() !== 404) {
                        throw $e;
                    }

                    Logger::info('History Gmail kedaluwarsa, fallback full sync', ['account_id' => $accountId]);
                    [$newHistoryId, $fetched] = $this->initialSync($gmail, $accountId, (int) $account['user_id']);
                    $deleted = 0;
                    $initial = true;
                }
            }

            // Manual sync juga mengisi email lama yang belum pernah masuk cache,
            // terutama folder Terkirim dan Spam yang tidak tercakup history.
            if (!$initial && $type === 'manual') {
                $fetched += $this->backfillFolders($gmail, $accountId, (int) $account['user_id']);
            }

            $now = date('Y-m-d H:i:s');
            Database::connection()->prepare(
                "UPDATE google_accounts
                 SET last_sync_at = ?, last_history_id = ?, last_error = NULL
                 WHERE id = ?"
            )->execute([$now, $newHistoryId, $accountId]);

            $this->scheduleNext($accountId, self::SYNC_INTERVAL_MINUTES);
            $this->finishHistory($historyId, 'success', $fetched, (int) $account['last_history_id'], $newHistoryId, $startedAt);

            return [
                'status' => 'success',
                'account_id' => $accountId,
                'fetched' => $fetched,
                'deleted' => $deleted,
                'message' => sprintf('%d pesan disinkronkan.', $fetched),
            ];
        } catch (OAuthException $e) {
            $this->markError($accountId, $e->getMessage(), $e->needsReauth);
            $this->scheduleNext($accountId, 5);
            $this->finishHistory($historyId, 'failed', $fetched, (int) $account['last_history_id'], null, $startedAt, $e->getMessage());

            return ['status' => 'failed', 'account_id' => $accountId, 'fetched' => $fetched, 'deleted' => 0, 'message' => $e->getMessage()];
        } catch (GoogleServiceException $e) {
            $status = (int) $e->getCode();
            $message = $status === 401
                ? 'Akses Gmail ditolak. Hubungkan ulang akun.'
                : ($status === 429 ? 'Kuota Gmail API tercapai. Coba lagi nanti.' : 'Sinkronisasi Gmail gagal.');
            $this->markError($accountId, $message, $status === 401);
            $this->scheduleNext($accountId, $status === 429 ? 15 : 5);
            $this->finishHistory($historyId, 'failed', $fetched, (int) $account['last_history_id'], null, $startedAt, $e->getMessage());

            return ['status' => 'failed', 'account_id' => $accountId, 'fetched' => $fetched, 'deleted' => 0, 'message' => $message];
        } catch (GmailException $e) {
            $this->markError($accountId, $e->getMessage(), $e->needsReauth);
            $this->scheduleNext($accountId, 5);
            $this->finishHistory($historyId, 'failed', $fetched, (int) $account['last_history_id'], null, $startedAt, $e->getMessage());

            return ['status' => 'failed', 'account_id' => $accountId, 'fetched' => $fetched, 'deleted' => 0, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            Logger::error('Sync exception', ['account_id' => $accountId, 'message' => $e->getMessage()]);
            $this->markError($accountId, 'Sinkronisasi gagal karena kesalahan server.', false);
            $this->scheduleNext($accountId, 5);
            $this->finishHistory($historyId, 'failed', $fetched, (int) $account['last_history_id'], null, $startedAt, $e->getMessage());

            return ['status' => 'failed', 'account_id' => $accountId, 'fetched' => $fetched, 'deleted' => 0, 'message' => 'Sinkronisasi gagal karena kesalahan server.'];
        } finally {
            Database::connection()->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function syncAllForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id FROM google_accounts
             WHERE user_id = ? AND is_active = 1 AND connection_status = 'connected'
             ORDER BY sort_order ASC, id ASC"
        );
        $stmt->execute([$userId]);

        $results = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $accountId) {
            $results[] = $this->syncAccount((int) $accountId, 'manual');
        }

        return $results;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function syncDueAccounts(int $limit = 20): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT ga.id
             FROM google_accounts ga
             INNER JOIN account_settings acs ON acs.google_account_id = ga.id
             WHERE ga.is_active = 1
               AND ga.connection_status = 'connected'
               AND acs.sync_enabled = 1
               AND (acs.next_sync_at IS NULL OR acs.next_sync_at <= ?)
             ORDER BY COALESCE(acs.next_sync_at, '1970-01-01') ASC
             LIMIT " . max(1, $limit)
        );
        $stmt->execute([date('Y-m-d H:i:s')]);

        $results = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $accountId) {
            $results[] = $this->syncAccount((int) $accountId, 'scheduled');
        }

        return $results;
    }

    /** @return array<int, array<string, mixed>> */
    public function historyForUser(int $userId, int $limit = 50): array
    {
        $this->pruneHistory($userId);

        $stmt = Database::connection()->prepare(
            'SELECT sh.*, ga.email AS account_email
             FROM sync_history sh
             INNER JOIN google_accounts ga ON ga.id = sh.google_account_id
             WHERE sh.user_id = ?
             ORDER BY sh.started_at DESC, sh.id DESC
             LIMIT ' . max(1, min(200, $limit))
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    public function latestForUser(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT sh.*, ga.email AS account_email
             FROM sync_history sh
             INNER JOIN google_accounts ga ON ga.id = sh.google_account_id
             WHERE sh.user_id = ?
             ORDER BY sh.started_at DESC, sh.id DESC
             LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Hapus riwayat sinkronisasi yang lebih tua dari masa simpan.
     *
     * @param int|null $userId Batasi ke satu pengguna; null untuk semua pengguna.
     */
    public function pruneHistory(?int $userId = null): int
    {
        $sql = 'DELETE FROM sync_history WHERE started_at < (NOW() - INTERVAL ' . self::HISTORY_TTL_HOURS . ' HOUR)';
        $params = [];

        if ($userId !== null) {
            $sql .= ' AND user_id = ?';
            $params[] = $userId;
        }

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    /**
     * @return array{0: int|null, 1: int}
     */
    private function initialSync(Gmail $gmail, int $accountId, int $userId): array
    {
        $profile = $gmail->users->getProfile('me');
        $startHistoryId = (int) ($profile->getHistoryId() ?? 0);

        // Inbox biasa, Terkirim, dan Spam dipisah agar email lama di folder
        // tersebut tetap masuk walau kotak masuk punya ribuan pesan.
        $ids = [];
        foreach ([
            ['in:anywhere newer_than:1y', self::INITIAL_MESSAGE_LIMIT],
            ['in:sent', self::BACKFILL_MESSAGE_LIMIT],
            ['in:spam', self::BACKFILL_MESSAGE_LIMIT],
        ] as [$query, $limit]) {
            foreach ($this->collectIds($gmail, $query, $limit) as $id) {
                $ids[$id] = true;
            }
        }

        $fetched = $this->syncMessages($gmail, $accountId, $userId, array_keys($ids));

        return [$startHistoryId > 0 ? $startHistoryId : null, $fetched];
    }

    private function backfillFolders(Gmail $gmail, int $accountId, int $userId): int
    {
        $ids = [];
        foreach (['in:sent', 'in:spam'] as $query) {
            foreach ($this->collectIds($gmail, $query, self::BACKFILL_MESSAGE_LIMIT) as $id) {
                $ids[$id] = true;
            }
        }

        $missing = $this->cache->missingIds($accountId, array_keys($ids));

        return $missing === [] ? 0 : $this->syncMessages($gmail, $accountId, $userId, $missing);
    }

    /**
     * @return array<int, string>
     */
    private function collectIds(Gmail $gmail, string $query, int $limit): array
    {
        $ids = [];
        $pageToken = null;
        $pages = 0;
        $maxPages = max(1, (int) ceil($limit / 100));

        do {
            $response = $gmail->users_messages->listUsersMessages('me', [
                'q' => $query,
                'maxResults' => 100,
                'pageToken' => $pageToken,
                'includeSpamTrash' => true,
            ]);

            foreach ((array) $response->getMessages() as $message) {
                $id = (string) $message->getId();
                if ($id !== '') {
                    $ids[$id] = true;
                }
            }

            $pageToken = $response->getNextPageToken();
            $pages++;
        } while ($pageToken !== null && count($ids) < $limit && $pages < $maxPages);

        return array_slice(array_keys($ids), 0, max(1, $limit));
    }

    /**
     * @return array{0: int|null, 1: int, 2: int}
     */
    private function incrementalSync(Gmail $gmail, int $accountId, int $userId, int $lastHistoryId): array
    {
        $ids = [];
        $deleted = [];
        $pageToken = null;
        $pages = 0;
        $newHistoryId = $lastHistoryId;

        do {
            $response = $gmail->users_history->listUsersHistory('me', [
                'startHistoryId' => (string) $lastHistoryId,
                'historyTypes' => ['messageAdded', 'messageDeleted', 'labelAdded', 'labelRemoved'],
                'maxResults' => 100,
                'pageToken' => $pageToken,
            ]);

            if ($response->getHistoryId() !== null) {
                $newHistoryId = (int) $response->getHistoryId();
            }

            foreach ((array) $response->getHistory() as $history) {
                foreach ((array) $history->getMessagesAdded() as $item) {
                    $id = (string) $item->getMessage()?->getId();
                    if ($id !== '') {
                        $ids[$id] = true;
                    }
                }

                foreach ((array) $history->getMessagesDeleted() as $item) {
                    $id = (string) $item->getMessage()?->getId();
                    if ($id !== '') {
                        $deleted[$id] = true;
                    }
                }

                foreach (array_merge((array) $history->getLabelsAdded(), (array) $history->getLabelsRemoved()) as $item) {
                    $id = (string) $item->getMessage()?->getId();
                    if ($id !== '') {
                        $ids[$id] = true;
                    }
                }
            }

            $pageToken = $response->getNextPageToken();
            $pages++;
        } while ($pageToken !== null && $pages < self::HISTORY_PAGE_LIMIT);

        foreach (array_keys($deleted) as $messageId) {
            if (!isset($ids[$messageId])) {
                $this->cache->remove($accountId, $messageId);
            }
        }

        $fetched = $ids === [] ? 0 : $this->syncMessages($gmail, $accountId, $userId, array_keys($ids));

        return [$newHistoryId, $fetched, count($deleted)];
    }

    /**
     * @param array<int, string> $messageIds
     */
    private function syncMessages(Gmail $gmail, int $accountId, int $userId, array $messageIds): int
    {
        $messageIds = array_values(array_unique(array_filter($messageIds)));
        if ($messageIds === []) {
            return 0;
        }

        $fetched = 0;

        foreach (array_chunk($messageIds, self::BATCH_SIZE) as $chunk) {
            $messages = $this->fetchMetadataBatch($gmail, $chunk);

            foreach ($messages as $messageId => $message) {
                if ($message instanceof Message) {
                    $meta = GmailMessageMapper::metadata($message);
                    $this->cache->upsert($accountId, $meta);
                    if (!empty($meta['is_unread'])) {
                        NotificationService::notifyNewMessages($accountId, $userId, [$meta]);
                    }
                    $fetched++;
                } else {
                    Logger::error('Gagal mengambil metadata email', [
                        'account_id' => $accountId,
                        'message_id' => $messageId,
                        'error' => $message instanceof Throwable ? $message->getMessage() : 'unknown',
                    ]);
                }
            }
        }

        return $fetched;
    }

    /**
     * @param array<int, string> $ids
     * @return array<string, Message|Throwable>
     */
    private function fetchMetadataBatch(Gmail $gmail, array $ids): array
    {
        $client = $gmail->getClient();
        $results = [];
        $batch = $gmail->createBatch();

        try {
            $client->setDefer(true);

            foreach ($ids as $id) {
                $request = $gmail->users_messages->get('me', $id, [
                    'format' => 'metadata',
                    'metadataHeaders' => ['From', 'To', 'Cc', 'Subject', 'Date', 'Message-ID'],
                ]);
                $batch->add($request, (string) $id);
            }
        } finally {
            $client->setDefer(false);
        }

        try {
            $responses = $batch->execute();
        } catch (Throwable $e) {
            Logger::error('Batch Gmail gagal, fallback per pesan', ['error' => $e->getMessage()]);

            return $this->fetchMetadataSequential($gmail, $ids);
        }

        if (!is_array($responses)) {
            return $this->fetchMetadataSequential($gmail, $ids);
        }

        foreach ($ids as $id) {
            $key = 'response-' . $id;
            $response = $responses[$key] ?? null;

            if ($response instanceof Message) {
                $results[$id] = $response;
            } elseif ($response instanceof Throwable) {
                $results[$id] = $response;
            }
        }

        $missing = array_diff($ids, array_keys($results));
        if ($missing !== []) {
            foreach ($this->fetchMetadataSequential($gmail, array_values($missing)) as $id => $message) {
                $results[$id] = $message;
            }
        }

        return $results;
    }

    /**
     * @param array<int, string> $ids
     * @return array<string, Message|Throwable>
     */
    private function fetchMetadataSequential(Gmail $gmail, array $ids): array
    {
        $results = [];

        foreach ($ids as $id) {
            try {
                $message = $gmail->users_messages->get('me', $id, [
                    'format' => 'metadata',
                    'metadataHeaders' => ['From', 'To', 'Cc', 'Subject', 'Date', 'Message-ID'],
                ]);
                if ($message instanceof Message) {
                    $results[$id] = $message;
                }
            } catch (Throwable $e) {
                $results[$id] = $e;
            }
        }

        return $results;
    }

    private function startHistory(int $accountId, int $userId, string $type): int
    {
        $type = in_array($type, ['initial', 'incremental', 'manual', 'scheduled'], true) ? $type : 'manual';

        $this->pruneHistory($userId);

        Database::connection()->prepare(
            'INSERT INTO sync_history (google_account_id, user_id, type, status, started_at)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$accountId, $userId, $type, 'running', date('Y-m-d H:i:s')]);

        return (int) Database::connection()->lastInsertId();
    }

    private function finishHistory(
        int $historyId,
        string $status,
        int $fetched,
        ?int $fromHistoryId,
        ?int $toHistoryId,
        float $startedAt,
        ?string $error = null,
    ): void {
        Database::connection()->prepare(
            'UPDATE sync_history
             SET status = ?, finished_at = ?, duration_ms = ?, messages_fetched = ?,
                 history_id_from = ?, history_id_to = ?, error_message = ?
             WHERE id = ?'
        )->execute([
            $status,
            date('Y-m-d H:i:s'),
            (int) round((microtime(true) - $startedAt) * 1000),
            $fetched,
            $fromHistoryId,
            $toHistoryId,
            $error !== null ? mb_substr($error, 0, 2000) : null,
            $historyId,
        ]);
    }

    private function scheduleNext(int $accountId, int $minutes): void
    {
        $next = date('Y-m-d H:i:s', time() + max(1, $minutes) * 60);

        Database::connection()->prepare(
            'INSERT INTO account_settings (google_account_id, sync_enabled, notify_new_mail, next_sync_at)
             VALUES (?, 1, 1, ?)
             ON DUPLICATE KEY UPDATE next_sync_at = VALUES(next_sync_at)'
        )->execute([$accountId, $next]);
    }

    private function markError(int $accountId, string $message, bool $needsReauth): void
    {
        Database::connection()->prepare(
            'UPDATE google_accounts SET last_error = ?, connection_status = ? WHERE id = ?'
        )->execute([
            mb_substr($message, 0, 1000),
            $needsReauth ? 'needs_reauth' : 'error',
            $accountId,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function account(int $accountId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM google_accounts WHERE id = ? LIMIT 1');
        $stmt->execute([$accountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}
