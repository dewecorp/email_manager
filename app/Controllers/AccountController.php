<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\SessionManager;
use App\Services\AccountService;
use App\Services\CategoryService;
use App\Services\OAuth\GoogleOAuthService;
use App\Services\OAuth\OAuthException;
use RuntimeException;

final class AccountController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly CategoryService $categories,
        private readonly GoogleOAuthService $oauth,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = SessionManager::user();

        return View::render('accounts/index', [
            'pageTitle' => 'Akun Google',
            'activeNav' => 'accounts',
            'accounts' => $this->accounts->listForUser((int) $user['id']),
            'categories' => $this->categories->listForUser((int) $user['id']),
            'oauthConfigured' => $this->oauth->isConfigured(),
            'oauthRedirectUri' => $this->oauth->redirectUri(),
            'pageScripts' => ['assets/js/accounts.js'],
        ]);
    }

    public function listJson(Request $request): Response
    {
        $user = SessionManager::user();

        return $this->ok(['accounts' => $this->accounts->listForUser((int) $user['id'])]);
    }

    public function statuses(Request $request): Response
    {
        $user = SessionManager::user();

        $status = $this->accounts->statusForUser((int) $user['id']);
        $status['oauth_configured'] = $this->oauth->isConfigured();

        return $this->ok($status);
    }

    public function startOAuth(Request $request): Response
    {
        $user = SessionManager::user();

        if (!$this->oauth->isConfigured()) {
            return $this->fail(
                'oauth_not_configured',
                'Google OAuth belum dikonfigurasi. Buka Pengaturan → Integrasi Google OAuth lalu isi Client ID, Client Secret, dan Redirect URI.',
                422,
            );
        }

        try {
            $authUrl = $this->oauth->start((int) $user['id'], 'add_account', null, '/accounts');
        } catch (OAuthException $e) {
            return $this->fail($e->errorCode, $e->getMessage(), 422);
        }

        return $this->ok(['auth_url' => $authUrl]);
    }

    public function reconnect(Request $request, string $id): Response
    {
        $user = SessionManager::user();
        $account = $this->accounts->findForUser((int) $user['id'], (int) $id);

        if ($account === null) {
            return $this->fail('not_found', 'Akun tidak ditemukan.', 404);
        }

        if ($account['connection_status'] === 'connected' && (bool) $account['has_refresh_token']) {
            return $this->fail(
                'already_connected',
                'Akun masih terhubung dan refresh token tersedia. Autentikasi ulang belum diperlukan.',
                422,
            );
        }

        if (!$this->oauth->isConfigured()) {
            return $this->fail(
                'oauth_not_configured',
                'Google OAuth belum dikonfigurasi. Buka Pengaturan → Integrasi Google OAuth untuk mengisi kredensial.',
                422,
            );
        }

        try {
            $authUrl = $this->oauth->start((int) $user['id'], 'reconnect', (int) $id, '/auth-manager');
        } catch (OAuthException $e) {
            return $this->fail($e->errorCode, $e->getMessage(), 422);
        }

        return $this->ok(['auth_url' => $authUrl]);
    }

    public function update(Request $request, string $id): Response
    {
        $user = SessionManager::user();
        $data = $request->json();

        $allowed = array_intersect_key($data, array_flip(['nickname', 'category_id', 'is_active', 'is_default']));

        if ($allowed === []) {
            return $this->fail('validation_error', 'Tidak ada perubahan yang dikirim.', 422);
        }

        try {
            $account = $this->accounts->update((int) $user['id'], (int) $id, $allowed);
        } catch (RuntimeException $e) {
            return $this->fail('update_failed', $e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 422);
        }

        return $this->ok(['account' => $account]);
    }

    public function setDefault(Request $request, string $id): Response
    {
        $user = SessionManager::user();

        try {
            $this->accounts->setDefault((int) $user['id'], (int) $id);
        } catch (RuntimeException $e) {
            return $this->fail('default_failed', $e->getMessage(), 404);
        }

        return $this->ok(['message' => 'Akun default diperbarui.']);
    }

    public function reorder(Request $request): Response
    {
        $user = SessionManager::user();
        $ids = $request->input('ids');

        if (!is_array($ids) || $ids === []) {
            return $this->fail('validation_error', 'Daftar akun wajib diisi.', 422);
        }

        $this->accounts->reorder((int) $user['id'], $ids);

        return $this->ok(['message' => 'Urutan akun disimpan.']);
    }

    public function disconnect(Request $request, string $id): Response
    {
        $user = SessionManager::user();

        try {
            $this->accounts->disconnect((int) $user['id'], (int) $id);
        } catch (RuntimeException $e) {
            return $this->fail('disconnect_failed', $e->getMessage(), 404);
        }

        return $this->ok(['message' => 'Koneksi OAuth diputus. Akun tetap tersimpan.']);
    }

    public function destroy(Request $request, string $id): Response
    {
        $user = SessionManager::user();
        $revoke = filter_var($request->query('revoke', '1'), FILTER_VALIDATE_BOOL);

        try {
            $this->accounts->delete((int) $user['id'], (int) $id, $revoke);
        } catch (RuntimeException $e) {
            return $this->fail('delete_failed', $e->getMessage(), 404);
        }

        return $this->ok(['message' => 'Akun dihapus dari aplikasi.']);
    }
}
