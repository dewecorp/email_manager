<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    public static function render(string $view, array $data = [], string $layout = 'layouts/app'): Response
    {
        $content = self::capture($view, $data);

        if ($layout === '') {
            return Response::html($content);
        }

        return Response::html(self::capture($layout, array_merge($data, ['content' => $content])));
    }

    public static function capture(string $view, array $data = []): string
    {
        $file = BASE_PATH . '/resources/views/' . $view . '.php';

        if (!is_file($file)) {
            throw new RuntimeException('View tidak ditemukan: ' . $view);
        }

        extract($data, EXTR_SKIP);
        ob_start();

        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
