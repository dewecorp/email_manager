<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\UpdateService;
use RuntimeException;
use Throwable;

final class UpdateController extends Controller
{
    public function __construct(private readonly UpdateService $updates)
    {
    }

    public function run(Request $request): Response
    {
        $user = auth_user();
        $role = (string) ($user['role'] ?? '');

        if (!in_array($role, ['owner', 'admin'], true)) {
            return $this->fail('forbidden', 'Hanya pemilik aplikasi yang dapat menjalankan pembaruan.', 403);
        }

        try {
            $result = $this->updates->run((int) ($user['id'] ?? 0));
        } catch (RuntimeException $e) {
            return $this->fail('update_failed', $e->getMessage(), ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 500);
        } catch (Throwable $e) {
            return $this->fail('update_failed', $e->getMessage(), 500);
        }

        return $this->ok($result);
    }
}
