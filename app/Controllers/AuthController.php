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

        if (!$user || !(int) $user['is_active'] || !password_verify($password, (string) $user['password_hash'])) {
            AuditLogger::log('login_failed', ['email' => $email]);
            return $this->fail('invalid_credentials', 'Email atau password salah.', 401);
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_ARGON2ID)) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_ARGON2ID), (int) $user['id']]);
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
}
