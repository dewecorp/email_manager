<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

final class ErrorHandler
{
    public static function register(bool $debug = false): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', $debug ? '1' : '0');

        set_exception_handler(static function (Throwable $e) use ($debug): void {
            Logger::error($e->getMessage(), [
                'file' => $e->getFile() . ':' . $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            if (!headers_sent()) {
                http_response_code(500);
            }

            $request = Request::capture((string) config('app.base_path', ''));

            if ($request->wantsJson()) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'ok' => false,
                    'error' => [
                        'code' => 'server_error',
                        'message' => $debug ? $e->getMessage() : 'Terjadi kesalahan pada server.',
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }

            echo View::capture('errors/500', [
                'pageTitle' => 'Kesalahan server',
                'debugMessage' => $debug ? $e->getMessage() : null,
            ]);
        });

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }

            // Deprecation tidak boleh mematikan request (mis. curl_close di PHP 8.5).
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return false;
            }

            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
    }
}
