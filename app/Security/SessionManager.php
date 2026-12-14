<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Database;
use PDO;

final class SessionManager
{
    private static ?array $user = null;
    private static bool $userLoaded = false;

    public static function start(): void
    {
        $config = (array) config('security.session', []);
        $secure = (bool) ($config['secure'] ?? false)
            || ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        $idleSeconds = max(300, (int) ($config['lifetime'] ?? 120) * 60);

        // Simpan sesi di storage sendiri. Folder /tmp hosting sering dibersihkan
        // cron lebih cepat dari batas idle, sehingga user ter-logout dini.
        $savePath = BASE_PATH . '/storage/sessions';
        if (!is_dir($savePath)) {
            @mkdir($savePath, 0775, true);
        }

        if (is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }

        // Jangan biarkan default php.ini (biasanya 1440 detik) memotong sesi.
        @ini_set('session.gc_maxlifetime', (string) max($idleSeconds, 86400));
        // GC dikelola sendiri agar tidak bergantung skrip pembersih hosting.
        @ini_set('session.gc_probability', '0');

        session_name((string) ($config['name'] ?? 'em_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        self::pruneSessionFiles($savePath, max($idleSeconds, 86400));

        if (empty($_SESSION['_csrf'])) {
            Csrf::token();
        }
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['login_at'] = time();
        self::$user = null;
        self::$userLoaded = false;

        Csrf::rotate();

        $now = date('Y-m-d H:i:s');
        $idle = (int) config('security.session.lifetime', 120);
        $expires = date('Y-m-d H:i:s', time() + $idle * 60);

        $stmt = Database::connection()->prepare(
            'INSERT INTO user_sessions (id, user_id, ip, user_agent, last_activity_at, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            hash('sha256', session_id()),
            (int) $user['id'],
            @inet_pton((string) ($_SERVER['REMOTE_ADDR'] ?? '')) ?: null,
            mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            $now,
            $expires,
            $now,
        ]);

        Database::connection()
            ->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')
            ->execute([$now, (int) $user['id']]);
    }

    public static function validate(): bool
    {
        if (empty($_SESSION['user_id'])) {
            return false;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, expires_at, created_at, revoked_at FROM user_sessions WHERE id = ? LIMIT 1'
        );
        $stmt->execute([hash('sha256', session_id())]);
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$session || $session['revoked_at'] !== null) {
            self::forget();
            return false;
        }

        $now = time();
        if (strtotime((string) $session['expires_at']) <= $now) {
            self::forget();
            return false;
        }

        $absolute = (int) config('security.session.absolute', 20160) * 60;
        if (strtotime((string) $session['created_at']) + $absolute <= $now) {
            self::forget();
            return false;
        }

        $idle = (int) config('security.session.lifetime', 120);
        $pdo->prepare('UPDATE user_sessions SET last_activity_at = ?, expires_at = ? WHERE id = ?')
            ->execute([
                date('Y-m-d H:i:s', $now),
                date('Y-m-d H:i:s', $now + $idle * 60),
                hash('sha256', session_id()),
            ]);

        // Pastikan file sesi ditulis ulang agar mtime-nya ikut diperbarui.
        $_SESSION['_last_seen'] = $now;

        return true;
    }

    public static function user(): ?array
    {
        if (self::$userLoaded) {
            return self::$user;
        }

        self::$userLoaded = true;

        if (empty($_SESSION['user_id'])) {
            return self::$user = null;
        }

        $stmt = Database::connection()->prepare(
            'SELECT id, name, email, role, is_active, last_login_at FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([(int) $_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !(int) $user['is_active']) {
            return self::$user = null;
        }

        return self::$user = $user;
    }

    public static function logout(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            Database::connection()
                ->prepare('DELETE FROM user_sessions WHERE id = ?')
                ->execute([hash('sha256', session_id())]);
        }

        self::forget();
    }

    public static function logoutAll(int $userId): void
    {
        Database::connection()
            ->prepare('UPDATE user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL')
            ->execute([date('Y-m-d H:i:s'), $userId]);

        self::forget();
    }

    /**
     * Bersihkan file sesi yang sudah terlalu lama, tanpa mengandalkan GC PHP.
     */
    private static function pruneSessionFiles(string $dir, int $maxAgeSeconds): void
    {
        if (!is_dir($dir) || random_int(1, 200) !== 1) {
            return;
        }

        $threshold = time() - $maxAgeSeconds;
        foreach (glob($dir . '/sess_*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $threshold) {
                @unlink($file);
            }
        }
    }

    private static function forget(): void
    {
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
            session_destroy();
        }

        self::$user = null;
        self::$userLoaded = false;
    }
}
