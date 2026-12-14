<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\AuditLogger;
use App\Security\RateLimiter;
use App\Security\SessionManager;
use PDO;

final class AuthController extends Controller
{
    public function showLogin(Request $request): Response
    {
        if (SessionManager::validate()) {
            return Response::redirect(url('/dashboard'));
        }

        return View::render('auth/login', ['pageTitle' => 'Masuk'], 'layouts/auth');
    }

    public function login(Request $request): Response
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            return $this->fail('validation_error', 'Email dan password wajib diisi dengan benar.', 422);
        }

        $bucket = 'login:' . $request->ip() . ':' . hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($bucket, 5, 900)) {
            AuditLogger::log('login_rate_limited', ['email' => $email]);
            return $this->fail(
                'rate_limited',
                'Terlalu banyak percobaan masuk. Coba lagi dalam 15 menit.',
                429,
            );
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !self::verifyPassword($password, (string) $user['password_hash'])) {
            AuditLogger::log('login_failed', ['email' => $email]);

            $hash = $user ? (string) $user['password_hash'] : '';
            if (str_starts_with($hash, '$argon2') && !defined('PASSWORD_ARGON2ID') && !function_exists('sodium_crypto_pwhash_str_verify')) {
                return $this->fail(
                    'password_algorithm_unsupported',
                    'Hash password akun ini memakai Argon2 dan server tidak bisa memverifikasinya. Setel ulang password lewat CLI: php bin/reset-password.php --email=' . $email . ' --password=PasswordBaru123',
                    500,
                );
            }

            return $this->fail('invalid_credentials', 'Email atau password salah.', 401);
        }

        if (!(int) $user['is_active']) {
            AuditLogger::log('login_inactive', ['email' => $email]);
            return $this->fail('account_inactive', 'Akun ini dinonaktifkan. Aktifkan kembali lewat database: UPDATE users SET is_active = 1 WHERE email = ...', 403);
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
        }

        RateLimiter::clear($bucket);
        SessionManager::login($user);
        AuditLogger::log('login', [], (int) $user['id']);

        return $this->ok(['redirect' => url('/dashboard')]);
    }

    public function logout(Request $request): Response
    {
        $user = SessionManager::user();

        if ($user) {
            AuditLogger::log('logout', [], (int) $user['id']);
        }

        SessionManager::logout();

        return $this->ok(['redirect' => url('/login')]);
    }

    public function logoutAll(Request $request): Response
    {
        $user = SessionManager::user();

        if ($user) {
            AuditLogger::log('logout_all_devices', [], (int) $user['id']);
            SessionManager::logoutAll((int) $user['id']);
        } else {
            SessionManager::logout();
        }

        return $this->ok(['redirect' => url('/login')]);
    }

    public function me(Request $request): Response
    {
        $user = SessionManager::user();

        if (!$user) {
            return $this->fail('unauthenticated', 'Sesi berakhir. Silakan masuk kembali.', 401);
        }

        return $this->ok([
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ]);
    }

    /**
     * Verifikasi password. Utama: bcrypt (PASSWORD_DEFAULT).
     * Hash Argon2 lama tetap bisa masuk lewat libsodium bila PHP tidak punya Argon2.
     */
    private static function verifyPassword(string $password, string $hash): bool
    {
        if ($hash === '') {
            return false;
        }

        if (password_verify($password, $hash)) {
            return true;
        }

        if (str_starts_with($hash, '$argon2') && function_exists('sodium_crypto_pwhash_str_verify')) {
            try {
                return sodium_crypto_pwhash_str_verify($hash, $password);
            } catch (\Throwable) {
                return false;
            }
        }

        return false;
    }
}
