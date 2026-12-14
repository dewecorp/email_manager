<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PDO;

final class HealthController extends Controller
{
    public function index(Request $request): Response
    {
        $database = 'ok';
        try {
            Database::connection()->query('SELECT 1');
        } catch (\Throwable $e) {
            $database = 'error';
        }

        return $this->ok([
            'app' => (string) config('app.name'),
            'status' => $database === 'ok' ? 'ok' : 'degraded',
            'database' => $database,
            'session' => [
                'idle_minutes' => (int) config('security.session.lifetime', 120),
                'gc_maxlifetime' => (int) ini_get('session.gc_maxlifetime'),
                'custom_save_path' => str_contains((string) ini_get('session.save_path'), 'storage'),
                'save_path_writable' => is_dir(BASE_PATH . '/storage/sessions')
                    && is_writable(BASE_PATH . '/storage/sessions'),
            ],
            'time' => date('c'),
        ], $database === 'ok' ? 200 : 503);
    }
}
