<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Security\Csrf;
use Closure;

final class CsrfMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $token = $request->header((string) config('security.csrf.header', 'X-CSRF-Token'))
            ?? (string) $request->input('_token', '');

        if (!Csrf::validate($token)) {
            return Response::json([
                'ok' => false,
                'error' => [
                    'code' => 'csrf_invalid',
                    'message' => 'Sesi keamanan tidak valid. Muat ulang halaman lalu coba lagi.',
                ],
            ], 419);
        }

        return $next($request);
    }
}
