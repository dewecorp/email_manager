<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Security\AuditLogger;
use App\Security\SessionManager;
use App\Services\AccountService;
use App\Services\OAuth\GoogleOAuthService;
use App\Services\OAuth\OAuthException;
use App\Services\OAuth\StateStore;

final class OAuthController extends Controller
{
    public function __construct(
        private readonly GoogleOAuthService $oauth,
        private readonly StateStore $states,
        private readonly AccountService $accounts,
    ) {
    }

    public function callback(Request $request): Response
    {
        $user = SessionManager::user();
        if ($user === null) {
            flash('error', 'Sesi berakhir. Silakan masuk kembali lalu hubungkan akun.');
            return Response::redirect(url('/login'));
        }

        $userId = (int) $user['id'];
        $state = (string) $request->query('state', '');
        $error = (string) $request->query('error', '');

        if ($state === '') {
            flash('error', 'Permintaan OAuth tidak valid: state tidak ditemukan.');
            return Response::redirect(url('/accounts'));
        }

        $stateData = $this->states->consume($state, $userId);
        if ($stateData === null) {
            AuditLogger::log('oauth_state_invalid', [], $userId);
            flash('error', 'Permintaan OAuth kedaluwarsa atau sudah digunakan. Silakan coba lagi.');
            return Response::redirect(url('/accounts'));
        }

        $redirectTo = $stateData['redirect_after'];

        if ($error !== '') {
            AuditLogger::log('oauth_denied', ['error' => $error], $userId);
            flash('error', 'Otorisasi Google dibatalkan atau ditolak. Tidak ada perubahan pada akun.');
            return Response::redirect(url($redirectTo));
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            flash('error', 'Kode otorisasi Google tidak ditemukan.');
            return Response::redirect(url($redirectTo));
        }

        try {
            $tokens = $this->oauth->exchangeCode($code, $stateData['verifier']);
            $profile = $this->oauth->fetchUserInfo($tokens['access_token']);

            $result = $this->accounts->storeConnection(
                $userId,
                $profile,
                $tokens,
                $stateData['intent'],
                $stateData['target_account_id'],
            );

            if ($result['is_new']) {
                flash('success', 'Akun ' . $result['email'] . ' berhasil dihubungkan.');
            } elseif ($result['duplicate']) {
                flash('info', 'Akun ' . $result['email'] . ' sudah terdaftar. Token diperbarui tanpa membuat duplikat.');
            } else {
                flash('success', 'Akun ' . $result['email'] . ' berhasil dihubungkan ulang.');
            }
        } catch (OAuthException $e) {
            Logger::error('OAuth callback gagal', ['code' => $e->errorCode]);
            AuditLogger::log('oauth_failed', ['code' => $e->errorCode], $userId);
            flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            Logger::error('OAuth callback exception', ['message' => $e->getMessage()]);
            AuditLogger::log('oauth_failed', ['code' => 'server_error'], $userId);
            flash('error', 'Terjadi kesalahan saat menghubungkan akun. Coba lagi.');
        }

        return Response::redirect(url($redirectTo));
    }
}
