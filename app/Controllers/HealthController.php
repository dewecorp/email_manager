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
            'time' => date('c'),
        ], $database === 'ok' ? 200 : 503);
    }
}
