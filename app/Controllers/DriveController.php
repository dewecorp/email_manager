<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Drive\DriveException;
use App\Services\Drive\DriveService;
use App\Services\Drive\DriveSyncService;
use Throwable;

final class DriveController extends Controller
{
    public function __construct(
        private readonly DriveService $drive,
        private readonly DriveSyncService $sync,
    ) {
    }

    public function overview(Request $request): Response
    {
        try {
            return $this->ok($this->drive->overview($this->userId()));
        } catch (Throwable $e) {
            return $this->fail('drive_overview_failed', $e->getMessage(), 500);
        }
    }

    public function index(Request $request): Response
    {
        [$accountIds, $view, $folderId, $q, $page, $perPage, $sort] = $this->listFilters($request);

        try {
            $result = $this->drive->list($this->userId(), [
                'account_ids' => $accountIds,
                'view' => $view,
                'folder_id' => $folderId,
                'q' => $q,
                'page' => $page,
                'per_page' => $perPage,
                'sort' => $sort,
            ]);
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_list_failed', $e->getMessage(), 500);
        }

        return $this->ok($result);
    }

    public function show(Request $request, string $accountId, string $fileId): Response
    {
        try {
            return $this->ok(['file' => $this->drive->detail($this->userId(), (int) $accountId, $fileId)]);
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_detail_failed', $e->getMessage(), 500);
        }
    }

    public function sync(Request $request): Response
    {
        $accountIds = $request->json()['account_ids'] ?? [];
        $accountIds = array_values(array_unique(array_filter(array_map('intval', (array) $accountIds))));
        $force = filter_var($request->json()['full'] ?? false, FILTER_VALIDATE_BOOL);

        try {
            if ($accountIds === []) {
                $results = $this->sync->syncUser($this->userId(), $force);
            } else {
                $results = [];
                foreach ($accountIds as $accountId) {
                    $results[] = $this->sync->syncAccount($this->userId(), $accountId, $force);
                }
            }
        } catch (Throwable $e) {
            return $this->fail('drive_sync_failed', $e->getMessage(), 500);
        }

        $failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'failed'));
        $updated = array_sum(array_map(static fn (array $r): int => (int) $r['fetched'], $results));

        return $this->ok([
            'results' => $results,
            'updated' => $updated,
            'failed' => $failed,
            'message' => $failed > 0
                ? $updated . ' file diperbarui, ' . $failed . ' akun gagal.'
                : $updated . ' file diperbarui dari Drive.',
        ]);
    }

    public function folder(Request $request): Response
    {
        $input = $this->payload($request);
        $accountId = (int) ($input['account_id'] ?? 0);
        $parentId = trim((string) ($input['parent_id'] ?? 'root'));
        $name = (string) ($input['name'] ?? '');

        try {
            return $this->ok(['folder' => $this->drive->createFolder($this->userId(), $accountId, $parentId, $name)]);
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_folder_failed', 'Gagal membuat folder Drive.', 500);
        }
    }

    public function upload(Request $request): Response
    {
        $input = $this->payload($request);
        $accountId = (int) ($input['account_id'] ?? 0);
        $parentId = trim((string) ($input['parent_id'] ?? 'root'));
        $file = $request->files()['file'] ?? null;

        if (!is_array($file)) {
            return $this->fail('drive_upload_missing', 'Pilih file terlebih dahulu.', 422);
        }

        try {
            return $this->ok(['file' => $this->drive->upload($this->userId(), $accountId, $parentId, $file)]);
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_upload_failed', 'Gagal mengunggah file ke Drive.', 500);
        }
    }

    public function preview(Request $request, string $accountId, string $fileId): Response
    {
        try {
            $download = $this->drive->download($this->userId(), (int) $accountId, $fileId, true);
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_preview_failed', 'Gagal memuat pratinjau Drive.', 500);
        }

        return $this->streamDownload($download, true);
    }

    public function download(Request $request, string $accountId, string $fileId): Response
    {
        try {
            $download = $this->drive->download(
                $this->userId(),
                (int) $accountId,
                $fileId,
                filter_var($request->query('inline', '0'), FILTER_VALIDATE_BOOL),
            );
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_download_failed', 'Gagal mengunduh file Drive.', 500);
        }

        $inline = filter_var($request->query('inline', '0'), FILTER_VALIDATE_BOOL);
        $safeInline = $inline && !in_array($download['mime_type'], [
            'text/html',
            'application/xhtml+xml',
            'image/svg+xml',
            'application/javascript',
        ], true);

        return $this->streamDownload($download, $safeInline);
    }

    /**
     * @param array<string, mixed> $download
     */
    private function streamDownload(array $download, bool $inline): Response
    {
        $filename = preg_replace('/[\r\n"\\\\]+/', '', (string) $download['filename']) ?: 'drive-file';
        $filename = trim($filename) !== '' ? $filename : 'drive-file';
        $ascii = preg_replace('/[^\x20-\x7E]+/', '_', $filename) ?: 'drive-file';

        $headers = [
            'Content-Type' => $download['mime_type'] !== '' ? $download['mime_type'] : 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        // Pratinjau tidak memakai Content-Disposition agar tidak dianggap unduhan
        // oleh download manager (IDM cs). Unduhan biasa tetap memakai attachment.
        if (!$inline) {
            $headers['Content-Disposition'] = 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename);
        }

        // Google export tidak memakai Content-Length karena ukuran hasil ekspor
        // bisa berbeda dari metadata file sumber.
        if (!$download['is_export'] && $download['size'] !== null && (int) $download['size'] > 0) {
            $headers['Content-Length'] = (string) (int) $download['size'];
        }

        // Jangan biarkan output compression merusak/memotong stream biner.
        @ini_set('zlib.output_compression', '0');

        return Response::stream($download['stream'], 200, $headers);
    }

    public function action(Request $request, string $accountId, string $fileId): Response
    {
        $action = (string) $request->input('action', '');
        $payload = $request->json();

        try {
            $result = $this->drive->action($this->userId(), (int) $accountId, $fileId, $action, $payload);
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_action_failed', 'Gagal menjalankan aksi Drive.', 500);
        }

        return $this->ok(['result' => $result]);
    }

    public function bulk(Request $request): Response
    {
        $action = (string) $request->input('action', '');
        $items = $request->input('items', []);

        if (!is_array($items) || $items === []) {
            return $this->fail('drive_bulk_empty', 'Tidak ada file yang dipilih.', 422);
        }

        try {
            $result = $this->drive->bulk($this->userId(), $items, $action);
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_bulk_failed', 'Gagal memproses aksi massal Drive.', 500);
        }

        return $this->ok($result);
    }

    public function copy(Request $request, string $accountId, string $fileId): Response
    {
        $targetAccountId = (int) $request->input('target_account_id', 0);
        $targetParentId = trim((string) $request->input('target_parent_id', 'root'));

        try {
            $file = $this->drive->copy($this->userId(), (int) $accountId, $fileId, $targetAccountId, $targetParentId);
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_copy_failed', 'Gagal menyalin file Drive.', 500);
        }

        return $this->ok(['file' => $file]);
    }

    public function quota(Request $request, string $accountId): Response
    {
        try {
            return $this->ok($this->drive->quota($this->userId(), (int) $accountId));
        } catch (DriveException $e) {
            return $this->failDrive($e);
        } catch (Throwable $e) {
            return $this->fail('drive_quota_failed', 'Gagal mengambil kuota Drive.', 500);
        }
    }

    private function userId(): int
    {
        return (int) auth_user()['id'];
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $json = $request->json();
        if ($json !== []) {
            return $json;
        }

        return $request->postAll();
    }

    private function failDrive(DriveException $e): Response
    {
        $details = $e->needsReauth ? ['needs_reauth' => true] : [];

        return $this->fail('drive_failed', $e->getMessage(), $e->httpStatus, $details);
    }

    /**
     * @return array{0: array<int, int>, 1: string, 2: string, 3: string, 4: int, 5: int, 6: string}
     */
    private function listFilters(Request $request): array
    {
        $accountIds = $request->query('account_ids', []);
        if (is_string($accountIds)) {
            $accountIds = preg_split('/[,\s]+/', $accountIds) ?: [];
        }
        $accountIds = array_values(array_unique(array_filter(array_map('intval', (array) $accountIds))));

        $view = (string) $request->query('view', 'root');
        if (!in_array($view, ['root', 'folder', 'shared', 'starred', 'recent', 'trash', 'all'], true)) {
            $view = 'root';
        }

        $folderId = trim((string) $request->query('folder_id', ''));
        if ($folderId !== '' && !preg_match('/^[A-Za-z0-9_-]{1,200}$/', $folderId)) {
            $folderId = '';
        }

        $q = mb_substr(trim((string) $request->query('q', '')), 0, 200);
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) $request->query('per_page', 50);

        $sort = (string) $request->query('sort', 'default');
        if (!in_array($sort, ['default', 'name', 'modified', 'size'], true)) {
            $sort = 'default';
        }

        return [$accountIds, $view, $folderId, $q, $page, $perPage, $sort];
    }
}
