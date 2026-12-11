<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Logger;
use App\Services\Gmail\GmailException;
use App\Services\Gmail\MessageService;
use App\Services\OAuth\OAuthException;
use Throwable;

final class MessageController extends Controller
{
    public function __construct(private readonly MessageService $messages)
    {
    }

    public function index(Request $request): Response
    {
        [$accountIds, $folder, $category, $q, $page, $perPage] = $this->listFilters($request);

        try {
            $result = $this->messages->listForUser((int) auth_user()['id'], [
                'account_ids' => $accountIds,
                'folder' => $folder,
                'category' => $category,
                'q' => $q,
                'page' => $page,
                'per_page' => $perPage,
            ]);
        } catch (Throwable $e) {
            return $this->fail('messages_failed', $e->getMessage(), 500);
        }

        return $this->ok($result);
    }

    public function show(Request $request, string $accountId, string $messageId): Response
    {
        try {
            $message = $this->messages->detail(
                (int) auth_user()['id'],
                (int) $accountId,
                $messageId,
                filter_var($request->query('block_images', '0'), FILTER_VALIDATE_BOOL),
            );
        } catch (GmailException $e) {
            return $this->fail('message_failed', $e->getMessage(), $e->httpStatus, ['needs_reauth' => $e->needsReauth]);
        } catch (OAuthException $e) {
            return $this->fail($e->errorCode, $e->getMessage(), 422, ['needs_reauth' => $e->needsReauth]);
        } catch (Throwable $e) {
            Logger::error('Gagal membuka email', [
                'account_id' => (int) $accountId,
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);

            if ((bool) config('app.debug', false)) {
                return $this->fail('message_failed', 'Email gagal dimuat: ' . $e->getMessage(), 500);
            }

            $hint = self::failureHint($e->getMessage());
            if ($hint !== null) {
                return $this->fail('message_failed', $hint, 500);
            }

            return $this->fail('message_failed', 'Email gagal dimuat. Coba lagi beberapa saat.', 500);
        }

        return $this->ok(['message' => $message]);
    }

    /**
     * Terjemahkan error teknis umum menjadi petunjuk yang bisa ditindaklanjuti.
     */
    private static function failureHint(string $error): ?string
    {
        $extensions = [
            'domdocument' => 'dom',
            'domelement' => 'dom',
            'domxpath' => 'dom',
            'finfo' => 'fileinfo',
            'iconv_' => 'iconv',
            'curl_' => 'curl',
            'openssl_' => 'openssl',
            'mb_' => 'mbstring',
            'sodium_' => 'sodium',
            'ziparchive' => 'zip',
        ];

        $lower = strtolower($error);

        foreach ($extensions as $needle => $extension) {
            if (str_contains($lower, $needle)) {
                return 'Ekstensi PHP "' . $extension . '" belum aktif di server. Aktifkan ekstensi tersebut lalu muat ulang halaman.';
            }
        }

        if (str_starts_with($error, 'SQLSTATE')) {
            return 'Terjadi masalah pada database. Pastikan skema terbaru sudah diterapkan dengan "php bin/migrate.php", lalu coba lagi.';
        }

        return null;
    }

    public function action(Request $request, string $accountId, string $messageId): Response
    {
        $action = (string) $request->input('action', '');

        try {
            $message = $this->messages->action((int) auth_user()['id'], (int) $accountId, $messageId, $action);
        } catch (GmailException $e) {
            return $this->fail('action_failed', $e->getMessage(), $e->httpStatus);
        }

        return $this->ok(['message' => $message]);
    }

    public function modify(Request $request, string $accountId, string $messageId): Response
    {        $add = $request->input('add_label_ids', []);
        $remove = $request->input('remove_label_ids', []);

        try {
            $message = $this->messages->modify(
                (int) auth_user()['id'],
                (int) $accountId,
                $messageId,
                is_array($add) ? $add : [(string) $add],
                is_array($remove) ? $remove : [(string) $remove],
            );
        } catch (GmailException $e) {
            return $this->fail('modify_failed', $e->getMessage(), $e->httpStatus);
        }

        return $this->ok(['message' => $message]);
    }

    public function bulk(Request $request): Response
    {
        $action = (string) $request->input('action', '');
        $items = $request->input('items', []);

        if (!is_array($items) || $items === []) {
            return $this->fail('bulk_empty', 'Tidak ada email yang dipilih.', 422);
        }

        try {
            $result = $this->messages->bulkAction((int) auth_user()['id'], $items, $action);
        } catch (GmailException $e) {
            return $this->fail('bulk_failed', $e->getMessage(), $e->httpStatus);
        }

        return $this->ok($result);
    }

    public function send(Request $request): Response
    {
        $isMultipart = str_contains((string) $request->header('Content-Type', ''), 'multipart/form-data');
        $input = $isMultipart ? $request->postAll() : $request->json();

        try {
            $result = $this->messages->send((int) auth_user()['id'], $input, $request->files());
        } catch (GmailException $e) {
            return $this->fail('send_failed', $e->getMessage(), $e->httpStatus);
        }

        return $this->ok(['message' => $result, 'notice' => 'Email berhasil dikirim melalui Gmail.']);
    }

    public function attachment(Request $request, string $accountId, string $messageId, string $attachmentId): Response
    {
        try {
            $attachment = $this->messages->attachment(
                (int) auth_user()['id'],
                (int) $accountId,
                $messageId,
                $attachmentId,
            );
        } catch (GmailException $e) {
            return $this->fail('attachment_failed', $e->getMessage(), $e->httpStatus);
        }

        $filename = preg_replace('/[\r\n"]+/', '', $attachment['filename']) ?: 'lampiran';
        $ascii = preg_replace('/[^\x20-\x7E]+/', '_', $filename) ?: 'attachment';

        return new Response($attachment['data'], 200, [
            'Content-Type' => $attachment['mime_type'] !== '' ? $attachment['mime_type'] : 'application/octet-stream',
            'Content-Length' => (string) $attachment['size'],
            'Content-Disposition' => 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{0: array<int, int>, 1: string, 2: string, 3: string, 4: int, 5: int}
     */
    private function listFilters(Request $request): array
    {
        $accountIds = $request->query('account_ids', []);
        if (is_string($accountIds)) {
            $accountIds = preg_split('/[,\s]+/', $accountIds) ?: [];
        }
        $accountIds = array_values(array_unique(array_filter(array_map('intval', (array) $accountIds))));

        $folder = (string) $request->query('folder', 'inbox');
        $category = (string) $request->query('category', 'all');
        if (!in_array($category, ['all', 'primary', 'social', 'promotions', 'updates', 'forums'], true)) {
            $category = 'all';
        }
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 200);
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) $request->query('per_page', 25);

        return [$accountIds, $folder, $category, $q, $page, $perPage];
    }
}
