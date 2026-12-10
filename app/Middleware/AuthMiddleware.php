<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Security\SessionManager;
use Closure;

final class AuthMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (SessionManager::validate()) {
            return $next($request);
        }

        if ($request->isApi()) {
            return Response::json([
                'ok' => false,
                'error' => [
                    'code' => 'unauthenticated',
                    'message' => 'Sesi berakhir. Silakan masuk kembali.',
                ],
            ], 401);
        }

        return Response::redirect(url('/login'));
    }
}
