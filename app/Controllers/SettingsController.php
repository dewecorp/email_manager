<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\SettingsService;
use RuntimeException;

final class SettingsController extends Controller
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    public function index(Request $request): Response
    {
        $user = auth_user();
        $userId = (int) $user['id'];
        $accounts = $this->settings->accounts($userId);
        $sessions = $this->settings->sessions($userId);

        $connected = count(array_filter($accounts, static fn (array $account): bool => $account['connection_status'] === 'connected'));
        $needsReauth = count(array_filter($accounts, static fn (array $account): bool => $account['connection_status'] === 'needs_reauth'));

        return View::render('settings/index', [
            'pageTitle' => 'Pengaturan',
            'activeNav' => 'settings',
            'pageScripts' => ['assets/js/settings.js'],
            'profile' => $this->settings->profile($userId),
            'accounts' => $accounts,
            'sessions' => $sessions,
            'oauth' => $this->settings->oauthStatus(),
            'summary' => [
                'accounts' => count($accounts),
                'connected' => $connected,
                'needs_reauth' => $needsReauth,
                'sessions' => count($sessions),
            ],
        ]);
    }

    public function updateProfile(Request $request): Response
    {
        $userId = (int) auth_user()['id'];

        try {
            $profile = $this->settings->updateProfile(
                $userId,
                (string) $request->input('name', ''),
                (string) $request->input('email', ''),
            );
        } catch (RuntimeException $e) {
            return $this->fail('profile_update_failed', $e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 422);
        }

        return $this->ok([
            'message' => 'Profil diperbarui.',
            'name' => $profile['name'],
            'email' => $profile['email'],
        ]);
    }

    public function changePassword(Request $request): Response
    {
        $userId = (int) auth_user()['id'];

        try {
            $this->settings->changePassword(
                $userId,
                (string) $request->input('current_password', ''),
                (string) $request->input('new_password', ''),
                (string) $request->input('confirm_password', ''),
            );
        } catch (RuntimeException $e) {
            return $this->fail('password_change_failed', $e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 422);
        }

        return $this->ok(['message' => 'Password berhasil diperbarui.']);
    }

    public function updateAccount(Request $request, string $id): Response
    {
        $userId = (int) auth_user()['id'];

        try {
            $fields = $this->settings->updateAccountSettings($userId, (int) $id, $request->json());
        } catch (RuntimeException $e) {
            return $this->fail('account_settings_failed', $e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 422);
        }

        return $this->ok(['message' => 'Pengaturan akun disimpan.', 'settings' => $fields]);
    }

    public function revokeSession(Request $request, string $id): Response
    {
        $userId = (int) auth_user()['id'];

        try {
            $this->settings->revokeSession($userId, $id);
        } catch (RuntimeException $e) {
            return $this->fail('session_revoke_failed', $e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 422);
        }

        return $this->ok(['message' => 'Sesi berhasil diakhiri.']);
    }

    public function revokeOtherSessions(Request $request): Response
    {
        $userId = (int) auth_user()['id'];

        try {
            $count = $this->settings->revokeOtherSessions($userId);
        } catch (RuntimeException $e) {
            return $this->fail('session_revoke_failed', $e->getMessage(), 422);
        }

        return $this->ok([
            'message' => $count === 0
                ? 'Tidak ada sesi lain yang aktif.'
                : sprintf('%d sesi lain berhasil diakhiri.', $count),
            'count' => $count,
        ]);
    }

    public function updateOAuthCredentials(Request $request): Response
    {
        $user = auth_user();

        if (!$this->canManageOAuth($user)) {
            return $this->fail('forbidden', 'Hanya pemilik atau admin yang dapat mengubah kredensial Google OAuth.', 403);
        }

        try {
            $oauth = $this->settings->saveOAuthCredentials((int) $user['id'], $request->json());
        } catch (RuntimeException $e) {
            return $this->fail('oauth_credentials_failed', $e->getMessage(), $e->getCode() >= 400 ? $e->getCode() : 422);
        }

        return $this->ok([
            'message' => 'Kredensial Google OAuth disimpan.',
            'oauth' => $oauth,
        ]);
    }

    public function resetOAuthCredentials(Request $request): Response
    {
        $user = auth_user();

        if (!$this->canManageOAuth($user)) {
            return $this->fail('forbidden', 'Hanya pemilik atau admin yang dapat menghapus kredensial Google OAuth.', 403);
        }

        try {
            $oauth = $this->settings->resetOAuthCredentials((int) $user['id']);
        } catch (RuntimeException $e) {
            return $this->fail('oauth_credentials_failed', $e->getMessage(), 422);
        }

        return $this->ok([
            'message' => 'Kredensial dashboard dihapus. Aplikasi kembali memakai nilai dari .env.',
            'oauth' => $oauth,
        ]);
    }

    /** @param array<string, mixed>|null $user */
    private function canManageOAuth(?array $user): bool
    {
        return in_array((string) ($user['role'] ?? ''), ['owner', 'admin'], true);
    }
}
