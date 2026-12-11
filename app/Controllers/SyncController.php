<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AccountService;
use App\Services\Gmail\SyncService;

final class SyncController extends Controller
{
    public function __construct(
        private readonly SyncService $sync,
        private readonly AccountService $accounts,
    ) {
    }

    public function run(Request $request): Response
    {
        $results = $this->sync->syncAllForUser((int) auth_user()['id']);
        $success = count(array_filter($results, static fn (array $row): bool => $row['status'] === 'success'));
        $failed = count(array_filter($results, static fn (array $row): bool => $row['status'] === 'failed'));

        return $this->ok([
            'results' => $results,
            'summary' => [
                'accounts' => count($results),
                'success' => $success,
                'failed' => $failed,
                'skipped' => count($results) - $success - $failed,
            ],
        ]);
    }

    public function account(Request $request, string $id): Response
    {
        $userId = (int) auth_user()['id'];
        $account = $this->accounts->findForUser($userId, (int) $id);

        if ($account === null) {
            return $this->fail('not_found', 'Akun tidak ditemukan.', 404);
        }

        if ($account['connection_status'] !== 'connected') {
            return $this->fail('account_not_connected', 'Akun perlu dihubungkan ulang sebelum sinkronisasi.', 409);
        }

        $result = $this->sync->syncAccount((int) $id, 'manual');

        return $this->ok(['result' => $result]);
    }

    public function status(Request $request): Response
    {
        $userId = (int) auth_user()['id'];
        $status = $this->accounts->statusForUser($userId);

        return $this->ok([
            'accounts' => $status['accounts'],
            'summary' => $status['summary'],
            'latest' => $this->sync->latestForUser($userId),
        ]);
    }

    public function history(Request $request): Response
    {
        $limit = (int) $request->query('limit', 100);

        return $this->ok([
            'history' => $this->sync->historyForUser((int) auth_user()['id'], $limit),
        ]);
    }
}
