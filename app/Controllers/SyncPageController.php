<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AccountService;
use App\Services\Gmail\SyncService;

final class SyncPageController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly SyncService $sync,
    ) {
    }

    public function index(Request $request): Response
    {
        $userId = (int) auth_user()['id'];

        return View::render('sync/index', [
            'pageTitle' => 'Sinkronisasi',
            'activeNav' => 'sync',
            'accounts' => $this->accounts->listForUser($userId),
            'history' => $this->sync->historyForUser($userId, 100),
            'latest' => $this->sync->latestForUser($userId),
            'pageScripts' => ['assets/js/sync.js'],
        ]);
    }
}
