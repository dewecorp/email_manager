<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\Drive\DriveService;
use Throwable;

final class DrivePageController extends Controller
{
    public function __construct(private readonly DriveService $drive)
    {
    }

    public function index(Request $request): Response
    {
        $userId = (int) auth_user()['id'];

        try {
            $overview = $this->drive->overview($userId);
            $accounts = $overview['accounts'];
            $counts = $overview['counts'];
        } catch (Throwable $e) {
            $accounts = [];
            $counts = [];
        }

        $view = (string) $request->query('view', 'root');
        if (!in_array($view, ['root', 'folder', 'shared', 'starred', 'recent', 'trash', 'all'], true)) {
            $view = 'root';
        }

        $accountIds = $request->query('account_ids', $request->query('account', []));
        if (!is_array($accountIds)) {
            $accountIds = preg_split('/[,\s]+/', (string) $accountIds) ?: [];
        }
        $accountIds = array_values(array_unique(array_filter(array_map('intval', (array) $accountIds))));

        $folderId = (string) $request->query('folder_id', '');

        return View::render('drive/index', [
            'pageTitle' => 'Google Drive',
            'activeNav' => 'drive',
            'accounts' => $accounts,
            'counts' => $counts,
            'initialFilters' => [
                'account_ids' => $accountIds,
                'view' => $view,
                'folder_id' => $folderId,
                'q' => (string) $request->query('q', ''),
                'from' => $request->query('from') === 'shared' ? 'shared' : '',
            ],
            'hasDriveAccount' => count(array_filter($accounts, static fn (array $a): bool => ($a['drive_ready'] ?? false) && $a['is_active'])) > 0,
            'previewAssets' => [
                'docx' => [
                    asset('assets/vendor/docx-preview/jszip.min.js'),
                    asset('assets/vendor/docx-preview/docx-preview.min.js'),
                ],
                'jszip' => [asset('assets/vendor/docx-preview/jszip.min.js')],
                'sheet' => [asset('assets/vendor/xlsx/xlsx.full.min.js')],
                'pptx' => [asset('assets/vendor/pptx-preview/pptx-preview.umd.js')],
                'markdown' => [
                    asset('assets/vendor/marked/marked.umd.js'),
                    asset('assets/vendor/dompurify/purify.min.js'),
                ],
                'purify' => [asset('assets/vendor/dompurify/purify.min.js')],
            ],
            'pageScripts' => ['assets/js/drive.js'],
        ]);
    }
}
