<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\SessionManager;
use App\Services\AccountService;
use App\Services\OAuth\GoogleOAuthService;

final class AuthManagerController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly GoogleOAuthService $oauth,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = SessionManager::user();
        $status = $this->accounts->statusForUser((int) $user['id']);

        return View::render('accounts/auth-manager', [
            'pageTitle' => 'Authentication Manager',
            'activeNav' => 'auth-manager',
            'status' => $status,
            'oauthConfigured' => $this->oauth->isConfigured(),
            'pageScripts' => ['assets/js/auth-manager.js'],
        ]);
    }
}
