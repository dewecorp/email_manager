<?php

declare(strict_types=1);

namespace App\Services\Gmail;

use App\Core\Logger;
use App\Security\AuditLogger;
use App\Services\AccountService;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Gmail;
use Google\Service\Gmail\Message;
use Throwable;

final class MessageService
{
    private const MAX_ATTACHMENT_BYTES = 20 * 1024 * 1024;
    private const MAX_TOTAL_ATTACHMENT_BYTES = 25 * 1024 * 1024;

    public function __construct(
        private readonly AccountService $accounts,
        private readonly GmailServiceFactory $gmailFactory,
        private readonly MessageCache $cache,
    ) {
    }

    /**
     * @param array{account_ids?: array<int, int>, folder?: string, q?: string, page?: int, per_page?: int} $filters
     * @return array<string, mixed>
     */
    public function listForUser(int $userId, array $filters): array
    {
        $result = $this->cache->listForUser($userId, $filters);
        $result['counts'] = $this->cache->countsForUser($userId, $filters);
        $result['unread_by_account'] = $this->cache->unreadByAccount($userId, $filters);

        return $result;
    }

    /** @return array<string, mixed> */
    public function detail(int $userId, int $accountId, string $messageId, bool $blockRemoteImages = true): array
    {
        $this->assertMessageId($messageId);
        $this->account($userId, $accountId);

        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        try {
            $message = $gmail->users_messages->get('me', $messageId, ['format' => 'full']);
        } catch (GoogleServiceException $e) {
            throw $this->mapGoogleException($e, 'Email tidak ditemukan atau sudah dihapus.');
        }

        if (!$message instanceof Message) {
            throw new GmailException('Respons Gmail tidak valid.', 502);
        }

        $detail = GmailMessageMapper::detail($message, $blockRemoteImages, $accountId, $messageId);

        $this->cache->upsert($accountId, array_merge($detail, [
            'gmail_message_id' => $messageId,
            'thread_id' => (string) $message->getThreadId(),
        ]));

        $cached = $this->cache->find($accountId, $messageId);
        if ($cached !== null) {
            $this->cache->replaceAttachments((int) $cached['id'], $detail['attachments']);
            $detail['is_starred'] = $cached['is_starred'];
            $detail['is_unread'] = $cached['is_unread'];
            $detail['folder'] = $cached['folder'];
        }

        if (!empty($detail['is_unread'])) {
            try {
                $updated = $gmail->users_messages->modify('me', $messageId, new \Google\Service\Gmail\ModifyMessageRequest([
                    'removeLabelIds' => ['UNREAD'],
                ]));
                if ($updated instanceof Message && is_array($updated->getLabelIds())) {
                    $this->cache->applyLabels($accountId, $messageId, $updated->getLabelIds());
                    $detail['is_unread'] = false;
                }
            } catch (Throwable $e) {
                Logger::error('Gagal menandai email dibaca', ['message' => $messageId, 'error' => $e->getMessage()]);
            }
        }

        return $detail;
    }

    /**
     * @param array<int, string> $addLabelIds
     * @param array<int, string> $removeLabelIds
     * @return array<string, mixed>
     */
    public function modify(int $userId, int $accountId, string $messageId, array $addLabelIds, array $removeLabelIds): array
    {
        $this->assertMessageId($messageId);
        $this->account($userId, $accountId);

        $add = $this->cleanLabelIds($addLabelIds);
        $remove = $this->cleanLabelIds($removeLabelIds);
        if ($add === [] && $remove === []) {
            throw new GmailException('Tidak ada perubahan label yang dikirim.', 422);
        }

        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        try {
            $message = $gmail->users_messages->modify('me', $messageId, new \Google\Service\Gmail\ModifyMessageRequest([
                'addLabelIds' => $add,
                'removeLabelIds' => $remove,
            ]));
        } catch (GoogleServiceException $e) {
            throw $this->mapGoogleException($e, 'Gagal memperbarui email.');
        }

        if ($message instanceof Message && is_array($message->getLabelIds())) {
            $this->cache->applyLabels($accountId, $messageId, $message->getLabelIds());
        } else {
            $this->cache->patchLabels($accountId, $messageId, $add, $remove);
        }

        return $this->cache->find($accountId, $messageId) ?? ['id' => 0];
    }

    /** @return array<string, mixed> */
    public function action(int $userId, int $accountId, string $messageId, string $action): array
    {
        $this->assertMessageId($messageId);
        $this->account($userId, $accountId);

        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        try {
            switch ($action) {
                case 'read':
                    return $this->modify($userId, $accountId, $messageId, [], ['UNREAD']);
                case 'unread':
                    return $this->modify($userId, $accountId, $messageId, ['UNREAD'], []);
                case 'star':
                    return $this->modify($userId, $accountId, $messageId, ['STARRED'], []);
                case 'unstar':
                    return $this->modify($userId, $accountId, $messageId, [], ['STARRED']);
                case 'important':
                    return $this->modify($userId, $accountId, $messageId, ['IMPORTANT'], []);
                case 'unimportant':
                    return $this->modify($userId, $accountId, $messageId, [], ['IMPORTANT']);
                case 'archive':
                    return $this->modify($userId, $accountId, $messageId, [], ['INBOX']);
                case 'move-inbox':
                    return $this->modify($userId, $accountId, $messageId, ['INBOX'], ['TRASH', 'SPAM']);
                case 'trash':
                    $message = $gmail->users_messages->trash('me', $messageId);
                    break;
                case 'untrash':
                    $message = $gmail->users_messages->untrash('me', $messageId);
                    break;
                case 'delete':
                    $gmail->users_messages->delete('me', $messageId);
                    $this->cache->remove($accountId, $messageId);
                    AuditLogger::log('email_delete_forever', ['message_id' => $messageId], $userId, $accountId, 'email', $messageId);

                    return ['id' => 0, 'gmail_message_id' => $messageId, 'deleted' => true];
                case 'spam':
                    return $this->modify($userId, $accountId, $messageId, ['SPAM'], ['INBOX']);
                case 'not-spam':
                    return $this->modify($userId, $accountId, $messageId, ['INBOX'], ['SPAM']);
                default:
                    throw new GmailException('Aksi email tidak dikenal.', 422);
            }
        } catch (GoogleServiceException $e) {
            if ($action === 'delete' && (int) $e->getCode() === 403) {
                throw new GmailException(
                    'Hapus permanen butuh izin Gmail penuh. Buka Authentication Manager, klik Reconnect pada akun ini, lalu coba lagi.',
                    403,
                    true,
                );
            }

            throw $this->mapGoogleException($e, 'Gagal menjalankan aksi email.');
        }

        if ($message instanceof Message && is_array($message->getLabelIds())) {
            $this->cache->applyLabels($accountId, $messageId, $message->getLabelIds());
        }

        $row = $this->cache->find($accountId, $messageId) ?? ['id' => 0];

        AuditLogger::log('email_' . str_replace('-', '_', $action), ['message_id' => $messageId], $userId, $accountId, 'email', $messageId);

        return $row;
    }

    /**
     * Apply one action to many messages across accounts.
     *
     * @param array<int, array{account_id?: mixed, message_id?: mixed}> $items
     * @return array{action: string, processed: int, failed: int, skipped: int, errors: array<int, array<string, mixed>>}
     */
    public function bulkAction(int $userId, array $items, string $action): array
    {
        $allowed = ['read', 'unread', 'star', 'unstar', 'archive', 'move-inbox', 'trash', 'untrash', 'spam', 'not-spam', 'delete'];
        if (!in_array($action, $allowed, true)) {
            throw new GmailException('Aksi massal tidak dikenal.', 422);
        }

        $requested = count($items);
        $items = array_slice($items, 0, 100);
        $processed = 0;
        $errors = [];

        foreach (array_slice($items, 0, 100) as $item) {
            $accountId = (int) ($item['account_id'] ?? 0);            $messageId = (string) ($item['message_id'] ?? '');

            if ($accountId <= 0 || $messageId === '') {
                continue;
            }

            try {
                $this->action($userId, $accountId, $messageId, $action);
                $processed++;
            } catch (GmailException $e) {
                $errors[] = [
                    'account_id' => $accountId,
                    'message_id' => $messageId,
                    'message' => $e->getMessage(),
                ];
            } catch (Throwable $e) {
                $errors[] = [
                    'account_id' => $accountId,
                    'message_id' => $messageId,
                    'message' => 'Gagal memproses email.',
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
     * @param array<string, mixed> $input
     * @param array<string, mixed> $files
     * @return array<string, mixed>
     */
    public function send(int $userId, array $input, array $files = []): array
    {
        $accountId = (int) ($input['account_id'] ?? 0);
        $account = $this->account($userId, $accountId);

        if ((int) $account['is_active'] !== 1) {
            throw new GmailException('Akun sedang nonaktif. Aktifkan akun terlebih dahulu.', 422);
        }

        $to = $this->recipients($input['to'] ?? '');
        $cc = $this->recipients($input['cc'] ?? '');
        $bcc = $this->recipients($input['bcc'] ?? '');
        $subject = trim((string) ($input['subject'] ?? ''));
        $html = (string) ($input['html'] ?? '');
        $text = isset($input['text']) ? (string) $input['text'] : null;

        if ($to === [] && $cc === [] && $bcc === []) {
            throw new GmailException('Minimal satu penerima wajib diisi.', 422);
        }

        if (mb_strlen($subject) > 998) {
            throw new GmailException('Subjek terlalu panjang.', 422);
        }

        if (mb_strlen($html) > 2_000_000) {
            throw new GmailException('Isi email terlalu besar.', 422);
        }

        if (trim($subject) === '' && trim($html) === '') {
            throw new GmailException('Subjek atau isi email wajib diisi.', 422);
        }

        $attachments = $this->uploadedAttachments($files);
        $fromName = (string) ($input['from_name'] ?? ($account['nickname'] ?: $account['display_name'] ?: ''));
        $threadId = isset($input['thread_id']) ? (string) $input['thread_id'] : '';

        if ($threadId !== '' && !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $threadId)) {
            throw new GmailException('Thread email tidak valid.', 422);
        }

        $raw = MimeBuilder::build([
            'from_email' => (string) $account['email'],
            'from_name' => $fromName,
            'to' => $to,
            'cc' => $cc,
            'bcc' => $bcc,
            'subject' => $subject !== '' ? $subject : '(tanpa subjek)',
            'html' => $html,
            'text' => $text,
            'in_reply_to' => $this->headerValue($input['in_reply_to'] ?? ''),
            'references' => $this->headerValue($input['references'] ?? ''),
            'attachments' => $attachments,
        ]);

        $message = new Message();
        $message->setRaw($raw);
        if ($threadId !== '') {
            $message->setThreadId($threadId);
        }

        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        try {
            $sent = $gmail->users_messages->send('me', $message);
        } catch (GoogleServiceException $e) {
            throw $this->mapGoogleException($e, 'Gmail menolak mengirim email.');
        }

        AuditLogger::log('email_sent', [
            'to' => implode(', ', $to),
            'subject' => mb_substr($subject, 0, 200),
            'attachments' => count($attachments),
        ], $userId, $accountId);

        // Simpan langsung ke cache agar folder Terkirim tidak menunggu sync.
        try {
            $sentMessage = $gmail->users_messages->get('me', (string) $sent->getId(), [
                'format' => 'metadata',
                'metadataHeaders' => ['From', 'To', 'Cc', 'Subject', 'Date', 'Message-ID'],
            ]);
            if ($sentMessage instanceof Message) {
                $this->cache->upsert($accountId, GmailMessageMapper::metadata($sentMessage));
            }
        } catch (Throwable $e) {
            Logger::error('Gagal menyimpan email terkirim ke cache', [
                'account_id' => $accountId,
                'message_id' => $sent->getId(),
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'id' => $sent->getId(),
            'thread_id' => $sent->getThreadId(),
            'label_ids' => $sent->getLabelIds() ?? [],
        ];
    }

    /** @param array<int, string> $attachments @return array{filename: string, mime_type: string, size: int, data: string} */
    public function attachment(int $userId, int $accountId, string $messageId, string $attachmentId): array
    {
        $this->assertMessageId($messageId);
        if (!preg_match('/^[A-Za-z0-9_-]{1,4096}$/', $attachmentId)) {
            throw new GmailException('Lampiran tidak valid.', 422);
        }

        $this->account($userId, $accountId);
        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        try {
            $body = $gmail->users_messages_attachments->get('me', $messageId, $attachmentId);
        } catch (GoogleServiceException $e) {
            throw $this->mapGoogleException($e, 'Lampiran tidak ditemukan.');
        }

        $data = (string) $body->getData();
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw new GmailException('Isi lampiran tidak valid.', 502);
        }

        if (strlen($decoded) > 25 * 1024 * 1024) {
            throw new GmailException('Lampiran terlalu besar untuk diunduh.', 413);
        }

        $metadata = $this->cache->findAttachment($accountId, $messageId, $attachmentId);

        return [
            'filename' => (string) ($metadata['filename'] ?? ('lampiran-' . $attachmentId)),
            'mime_type' => (string) ($metadata['mime_type'] ?? 'application/octet-stream'),
            'size' => strlen($decoded),
            'data' => $decoded,
        ];
    }

    /** @return array<string, mixed> */
    private function account(int $userId, int $accountId): array
    {
        $account = $this->accounts->findForUser($userId, $accountId);
        if ($account === null) {
            throw new GmailException('Akun tidak ditemukan.', 404);
        }
        if ((bool) $account['has_refresh_token'] === false && $account['connection_status'] !== 'connected') {
            throw new GmailException('Akun belum terhubung. Hubungkan ulang akun terlebih dahulu.', 409, true);
        }

        return $account;
    }

    private function assertMessageId(string $messageId): void
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $messageId)) {
            throw new GmailException('ID email tidak valid.', 422);
        }
    }

    /** @param array<int, string> $ids @return array<int, string> */
    private function cleanLabelIds(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $id = trim((string) $id);
            if ($id !== '' && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
                $clean[] = $id;
            }
        }

        return array_values(array_unique($clean));
    }

    /** @return array<int, string> */
    private function recipients(mixed $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[,;]+/', (string) $value);
        $clean = [];

        foreach ((array) $items as $item) {
            $item = trim((string) $item);
            if ($item === '') {
                continue;
            }
            if (!filter_var($item, FILTER_VALIDATE_EMAIL)) {
                throw new GmailException('Alamat email tidak valid: ' . $item, 422);
            }
            $clean[] = mb_strtolower($item);
        }

        return array_values(array_unique($clean));
    }

    private function headerValue(mixed $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', (string) $value));
    }

    /**
     * @param array<string, mixed> $files
     * @return array<int, array{name: string, mime: string, data: string}>
     */
    private function uploadedAttachments(array $files): array
    {
        $field = $files['attachments'] ?? null;
        if (!is_array($field) || !isset($field['name'])) {
            return [];
        }

        $names = is_array($field['name']) ? $field['name'] : [$field['name']];
        $tmpNames = is_array($field['tmp_name']) ? $field['tmp_name'] : [$field['tmp_name']];
        $sizes = is_array($field['size']) ? $field['size'] : [$field['size']];
        $errors = is_array($field['error']) ? $field['error'] : [$field['error']];
        $types = is_array($field['type'] ?? null) ? $field['type'] : [$field['type'] ?? ''];

        $result = [];
        $total = 0;

        foreach ($names as $index => $name) {
            $error = (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                throw new GmailException('Gagal mengunggah lampiran. Kode: ' . $error, 422);
            }

            $tmp = (string) ($tmpNames[$index] ?? '');
            $size = (int) ($sizes[$index] ?? 0);
            if ($tmp === '' || !is_file($tmp)) {
                throw new GmailException('File lampiran tidak ditemukan.', 422);
            }
            if ($size <= 0) {
                throw new GmailException('File lampiran kosong.', 422);
            }
            if ($size > self::MAX_ATTACHMENT_BYTES) {
                throw new GmailException('Setiap lampiran maksimal 20 MB.', 413);
            }

            $total += $size;
            if ($total > self::MAX_TOTAL_ATTACHMENT_BYTES) {
                throw new GmailException('Total lampiran maksimal 25 MB.', 413);
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($tmp);
            $mime = $mime !== '' ? $mime : (string) ($types[$index] ?? 'application/octet-stream');
            $data = file_get_contents($tmp);
            if ($data === false) {
                throw new GmailException('Gagal membaca file lampiran.', 500);
            }

            $result[] = [
                'name' => (string) $name,
                'mime' => $mime,
                'data' => $data,
            ];
        }

        return $result;
    }

    private function mapGoogleException(GoogleServiceException $e, string $fallback): GmailException
    {
        $status = (int) $e->getCode();
        $message = $e->getMessage();

        Logger::error('Gmail API error', ['status' => $status, 'message' => mb_substr($message, 0, 300)]);

        return match (true) {
            $status === 401 => new GmailException('Sesi Gmail tidak valid. Hubungkan ulang akun.', 401, true),
            $status === 403 => new GmailException('Akses Gmail ditolak. Periksa izin akun atau kuota API.', 403),
            $status === 404 => new GmailException('Email tidak ditemukan atau sudah dihapus.', 404),
            $status === 429 => new GmailException('Kuota Gmail API tercapai. Coba lagi beberapa saat.', 429),
            default => new GmailException($fallback, $status >= 400 && $status < 600 ? $status : 502),
        };
    }
}
