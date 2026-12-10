<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AccountService;

class InboxController extends Controller
{
    public function __construct(private readonly AccountService $accounts)
    {
    }

    public function index(Request $request): Response
    {
        return $this->render($request, 'inbox');
    }

    protected function render(Request $request, string $mode): Response
    {
        $userId = (int) auth_user()['id'];
        $accounts = $this->accounts->listForUser($userId);

        $folder = (string) $request->query('folder', 'inbox');
        $category = (string) $request->query('category', 'all');
        if (!in_array($category, ['all', 'primary', 'social', 'promotions', 'updates', 'forums'], true)) {
            $category = 'all';
        }
        $accountIds = $request->query('account_ids', $request->query('account', []));
        if (!is_array($accountIds)) {
            $accountIds = array_filter(array_map('intval', preg_split('/[,\s]+/', (string) $accountIds) ?: []));
        }
        $accountIds = array_values(array_unique(array_map('intval', (array) $accountIds)));

        return View::render('inbox/index', [
            'pageTitle' => $mode === 'search' ? 'Pencarian Email' : 'Unified Inbox',
            'activeNav' => $mode,
            'mode' => $mode,
            'accounts' => $accounts,
            'initialFilters' => [
                'account_ids' => $accountIds,
                'folder' => $folder !== '' ? $folder : 'inbox',
                'category' => $category,
                'q' => (string) $request->query('q', ''),
            ],
            'hasConnectedAccount' => count(array_filter($accounts, static fn (array $a): bool => $a['connection_status'] === 'connected' && (int) $a['is_active'] === 1)) > 0,
            'pageScripts' => ['assets/js/inbox.js'],
        ]);
    }
}
