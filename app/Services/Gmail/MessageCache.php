<?php

declare(strict_types=1);

namespace App\Services\Gmail;

use App\Core\Database;
use PDO;

final class MessageCache
{
    /** @param array<string, mixed> $data */
    public function upsert(int $accountId, array $data): void
    {
        $labelIds = array_values(array_filter((array) ($data['label_ids'] ?? []), 'is_string'));
        $toEmails = array_values((array) ($data['to_emails'] ?? []));
        $ccEmails = array_values((array) ($data['cc_emails'] ?? []));

        Database::connection()->prepare(
            'INSERT INTO email_cache
                (google_account_id, gmail_message_id, thread_id, history_id, from_name, from_email,
                 to_emails, cc_emails, subject, snippet, internal_date, is_unread, is_starred,
                 is_important, has_attachment, label_ids, folder, category, size_estimate)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                thread_id = VALUES(thread_id),
                history_id = VALUES(history_id),
                from_name = VALUES(from_name),
                from_email = VALUES(from_email),
                to_emails = VALUES(to_emails),
                cc_emails = VALUES(cc_emails),
                subject = VALUES(subject),
                snippet = VALUES(snippet),
                internal_date = VALUES(internal_date),
                is_unread = VALUES(is_unread),
                is_starred = VALUES(is_starred),
                is_important = VALUES(is_important),
                has_attachment = VALUES(has_attachment),
                label_ids = VALUES(label_ids),
                folder = VALUES(folder),
                category = VALUES(category),
                size_estimate = VALUES(size_estimate),
                cached_at = CURRENT_TIMESTAMP'
        )->execute([
            $accountId,
            (string) $data['gmail_message_id'],
            (string) $data['thread_id'],
            $data['history_id'] ?? null,
            $data['from_name'] ?? null,
            $data['from_email'] ?? null,
            json_encode($toEmails, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($ccEmails, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $data['subject'] ?? null,
            $data['snippet'] ?? null,
            $data['internal_date'] ?? date('Y-m-d H:i:s'),
            (int) ($data['is_unread'] ?? 0),
            (int) ($data['is_starred'] ?? 0),
            (int) ($data['is_important'] ?? 0),
            (int) ($data['has_attachment'] ?? 0),
            json_encode($labelIds, JSON_UNESCAPED_SLASHES),
            (string) ($data['folder'] ?? 'inbox'),
            (string) ($data['category'] ?? 'primary'),
            (int) ($data['size_estimate'] ?? 0),
        ]);
    }

    public function remove(int $accountId, string $messageId): void
    {
        Database::connection()
            ->prepare('DELETE FROM email_cache WHERE google_account_id = ? AND gmail_message_id = ?')
            ->execute([$accountId, $messageId]);
    }

    /**
     * @param array<int, string> $messageIds
     * @return array<int, string>
     */
    public function missingIds(int $accountId, array $messageIds): array
    {
        $messageIds = array_values(array_unique(array_filter($messageIds)));
        if ($messageIds === []) {
            return [];
        }

        $existing = [];
        foreach (array_chunk($messageIds, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = Database::connection()->prepare(
                'SELECT gmail_message_id FROM email_cache
                 WHERE google_account_id = ? AND gmail_message_id IN (' . $placeholders . ')'
            );
            $stmt->execute(array_merge([$accountId], $chunk));
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $existing[(string) $id] = true;
            }
        }

        return array_values(array_filter(
            $messageIds,
            static fn (string $id): bool => !isset($existing[$id]),
        ));
    }

    /** @param array<int, string> $labelIds */
    public function applyLabels(int $accountId, string $messageId, array $labelIds): void
    {
        $labelIds = array_values(array_filter($labelIds, 'is_string'));

        Database::connection()->prepare(
            'UPDATE email_cache
             SET label_ids = ?, is_unread = ?, is_starred = ?, is_important = ?, folder = ?, category = ?
             WHERE google_account_id = ? AND gmail_message_id = ?'
        )->execute([
            json_encode($labelIds, JSON_UNESCAPED_SLASHES),
            in_array('UNREAD', $labelIds, true) ? 1 : 0,
            in_array('STARRED', $labelIds, true) ? 1 : 0,
            in_array('IMPORTANT', $labelIds, true) ? 1 : 0,
            GmailMessageMapper::folderFromLabels($labelIds),
            GmailMessageMapper::categoryFromLabels($labelIds),
            $accountId,
            $messageId,
        ]);
    }

    /** @param array<int, string> $newLabelIds @param array<int, string> $removeLabelIds */
    public function patchLabels(int $accountId, string $messageId, array $newLabelIds, array $removeLabelIds): void
    {
        $row = $this->find($accountId, $messageId);
        if ($row === null) {
            return;
        }

        $labelIds = array_values(array_unique(array_merge(
            array_diff($row['label_ids'], $removeLabelIds),
            $newLabelIds,
        )));

        $this->applyLabels($accountId, $messageId, $labelIds);
    }

    /**
     * @param array<int, array<string, mixed>> $attachments
     */
    public function replaceAttachments(int $emailCacheId, array $attachments): void
    {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM email_attachments WHERE email_cache_id = ?')->execute([$emailCacheId]);

        $stmt = $pdo->prepare(
            'INSERT INTO email_attachments
                (email_cache_id, gmail_attachment_id, filename, mime_type, size_bytes, content_id, is_inline)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($attachments as $attachment) {
            $attachmentId = (string) ($attachment['id'] ?? '');
            if ($attachmentId === '') {
                continue;
            }

            $stmt->execute([
                $emailCacheId,
                $attachmentId,
                mb_substr((string) ($attachment['filename'] ?? 'lampiran'), 0, 255),
                mb_substr((string) ($attachment['mime_type'] ?? 'application/octet-stream'), 0, 120),
                (int) ($attachment['size'] ?? 0),
                isset($attachment['content_id']) && $attachment['content_id'] !== '' ? mb_substr((string) $attachment['content_id'], 0, 255) : null,
                !empty($attachment['is_inline']) ? 1 : 0,
            ]);
        }
    }

    /** @return array<string, mixed>|null */
    public function findAttachment(int $accountId, string $messageId, string $attachmentId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.*
             FROM email_attachments a
             INNER JOIN email_cache ec ON ec.id = a.email_cache_id
             WHERE ec.google_account_id = ? AND ec.gmail_message_id = ? AND a.gmail_attachment_id = ?
             LIMIT 1'
        );
        $stmt->execute([$accountId, $messageId, $attachmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    public function find(int $accountId, string $messageId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM email_cache WHERE google_account_id = ? AND gmail_message_id = ? LIMIT 1'
        );
        $stmt->execute([$accountId, $messageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrate($row) : null;
    }

    /**
     * @param array{account_ids?: array<int, int>, folder?: string, q?: string, page?: int, per_page?: int} $filters
     * @return array{messages: array<int, array<string, mixed>>, page: int, per_page: int, total: int, has_more: bool}
     */
    public function listForUser(int $userId, array $filters): array
    {
        $pdo = Database::connection();
        [$where, $params] = $this->buildWhere($userId, $filters);

        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = (int) ($filters['per_page'] ?? 25);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 25;
        $offset = ($page - 1) * $perPage;

        $count = $pdo->prepare('SELECT COUNT(*) FROM email_cache ec INNER JOIN google_accounts ga ON ga.id = ec.google_account_id WHERE ' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $sql = 'SELECT ec.*, ga.email AS account_email, ga.nickname AS account_nickname,
                       ga.display_name AS account_display_name, ga.avatar_url AS account_avatar
                FROM email_cache ec
                INNER JOIN google_accounts ga ON ga.id = ec.google_account_id
                WHERE ' . $where . '
                ORDER BY ec.internal_date DESC, ec.id DESC
                LIMIT ' . $perPage . ' OFFSET ' . $offset;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $messages = array_map(fn (array $row): array => $this->hydrate($row, true), $stmt->fetchAll(PDO::FETCH_ASSOC));

        return [
            'messages' => $messages,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'has_more' => $offset + count($messages) < $total,
        ];
    }

    /**
     * @param array{account_ids?: array<int, int>, folder?: string, q?: string} $filters
     * @return array<string, mixed>
     */
    public function countsForUser(int $userId, array $filters = []): array
    {
        $pdo = Database::connection();
        [$where, $params] = $this->buildWhere($userId, array_merge($filters, ['folder' => 'counts', 'category' => 'all']));

        $stmt = $pdo->prepare(
            'SELECT
                SUM(ec.folder = "inbox") AS inbox,
                SUM(ec.is_unread = 1 AND ec.folder NOT IN ("trash", "spam")) AS unread,
                SUM(ec.is_starred = 1 AND ec.folder NOT IN ("trash", "spam")) AS starred,
                SUM(ec.folder = "sent") AS sent,
                SUM(ec.folder = "archive") AS archive,
                SUM(ec.folder = "trash") AS trash,
                SUM(ec.folder = "spam") AS spam,
                SUM(ec.folder = "inbox" AND ec.category = "primary") AS category_primary,
                SUM(ec.folder = "inbox" AND ec.category = "social") AS category_social,
                SUM(ec.folder = "inbox" AND ec.category = "promotions") AS category_promotions,
                SUM(ec.folder = "inbox" AND ec.category = "updates") AS category_updates,
                SUM(ec.folder = "inbox" AND ec.category = "forums") AS category_forums,
                SUM(ec.folder NOT IN ("trash", "spam")) AS all_messages,
                SUM(ec.folder NOT IN ("trash", "spam")) AS total
             FROM email_cache ec
             INNER JOIN google_accounts ga ON ga.id = ec.google_account_id
             WHERE ' . $where
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return array_map(static fn ($value): int => (int) $value, [
            'inbox' => $row['inbox'] ?? 0,
            'unread' => $row['unread'] ?? 0,
            'starred' => $row['starred'] ?? 0,
            'sent' => $row['sent'] ?? 0,
            'archive' => $row['archive'] ?? 0,
            'trash' => $row['trash'] ?? 0,
            'spam' => $row['spam'] ?? 0,
            'category_primary' => $row['category_primary'] ?? 0,
            'category_social' => $row['category_social'] ?? 0,
            'category_promotions' => $row['category_promotions'] ?? 0,
            'category_updates' => $row['category_updates'] ?? 0,
            'category_forums' => $row['category_forums'] ?? 0,
            'all' => $row['all_messages'] ?? 0,
            'total' => $row['total'] ?? 0,
        ]);
    }

    /**
     * @param array{account_ids?: array<int, int>, folder?: string, q?: string} $filters
     * @return array<int, array{account_id: int, unread: int}>
     */
    public function unreadByAccount(int $userId, array $filters = []): array
    {
        $pdo = Database::connection();
        [$where, $params] = $this->buildWhere($userId, array_merge($filters, ['folder' => 'all']));

        $stmt = $pdo->prepare(
            'SELECT ec.google_account_id, SUM(ec.is_unread = 1 AND ec.folder NOT IN ("trash", "spam")) AS unread
             FROM email_cache ec
             INNER JOIN google_accounts ga ON ga.id = ec.google_account_id
             WHERE ' . $where . '
             GROUP BY ec.google_account_id'
        );
        $stmt->execute($params);

        return array_map(static fn (array $row): array => [
            'account_id' => (int) $row['google_account_id'],
            'unread' => (int) $row['unread'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function buildWhere(int $userId, array $filters): array
    {
        $where = ['ga.user_id = ?'];
        $params = [$userId];

        $accountIds = array_values(array_filter(array_map('intval', (array) ($filters['account_ids'] ?? []))));
        if ($accountIds !== []) {
            $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
            $where[] = 'ec.google_account_id IN (' . $placeholders . ')';
            array_push($params, ...$accountIds);
        }

        $folder = (string) ($filters['folder'] ?? 'inbox');
        $folder = in_array($folder, ['inbox', 'unread', 'starred', 'sent', 'archive', 'trash', 'spam', 'all', 'counts'], true)
            ? $folder
            : 'inbox';

        switch ($folder) {
            case 'counts':
                break;
            case 'unread':
                $where[] = 'ec.is_unread = 1 AND ec.folder NOT IN ("trash", "spam")';
                break;
            case 'starred':
                $where[] = 'ec.is_starred = 1 AND ec.folder NOT IN ("trash", "spam")';
                break;
            case 'all':
                $where[] = 'ec.folder NOT IN ("trash", "spam")';
                break;
            default:
                $where[] = 'ec.folder = ?';
                $params[] = $folder;
        }

        $category = (string) ($filters['category'] ?? 'all');
        if (in_array($category, ['primary', 'social', 'promotions', 'updates', 'forums'], true)) {
            $where[] = 'ec.category = ?';
            $params[] = $category;
        }

        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($query, 0, 200)) . '%';
            $where[] = '(ec.subject LIKE ? OR ec.snippet LIKE ? OR ec.from_name LIKE ? OR ec.from_email LIKE ? OR ec.to_emails LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        return [implode(' AND ', $where), $params];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function hydrate(array $row, bool $withAccount = false): array
    {
        $messages = [
            'id' => (int) $row['id'],
            'account_id' => (int) $row['google_account_id'],
            'gmail_message_id' => (string) $row['gmail_message_id'],
            'thread_id' => (string) $row['thread_id'],
            'from_name' => (string) ($row['from_name'] ?? ''),
            'from_email' => (string) ($row['from_email'] ?? ''),
            'to_emails' => $this->decodeJsonList($row['to_emails'] ?? null),
            'cc_emails' => $this->decodeJsonList($row['cc_emails'] ?? null),
            'subject' => (string) ($row['subject'] ?? '(tanpa subjek)'),
            'snippet' => (string) ($row['snippet'] ?? ''),
            'internal_date' => (string) $row['internal_date'],
            'date' => date('c', strtotime((string) $row['internal_date'])),
            'timestamp' => strtotime((string) $row['internal_date']) ?: 0,
            'is_unread' => (int) $row['is_unread'] === 1,
            'is_starred' => (int) $row['is_starred'] === 1,
            'is_important' => (int) $row['is_important'] === 1,
            'has_attachment' => (int) $row['has_attachment'] === 1,
            'label_ids' => $this->decodeJsonList($row['label_ids'] ?? null),
            'folder' => (string) $row['folder'],
            'category' => (string) ($row['category'] ?? 'primary'),
            'size_estimate' => (int) ($row['size_estimate'] ?? 0),
        ];

        if ($withAccount) {
            $messages['account'] = [
                'id' => (int) $row['google_account_id'],
                'email' => (string) ($row['account_email'] ?? ''),
                'nickname' => $row['account_nickname'] ?? null,
                'display_name' => $row['account_display_name'] ?? null,
                'avatar_url' => $row['account_avatar'] ?? null,
            ];
        }

        return $messages;
    }

    /** @return array<int, mixed> */
    private function decodeJsonList(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }
}
