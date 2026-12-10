<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;

abstract class Controller
{
    protected function ok(mixed $data = [], int $status = 200): Response
    {
        return Response::json(['ok' => true, 'data' => $data], $status);
    }

    protected function fail(string $code, string $message, int $status = 400, array $details = []): Response
    {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return Response::json(['ok' => false, 'error' => $error], $status);
    }
}
