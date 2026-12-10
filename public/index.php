<?php

declare(strict_types=1);

use App\Core\Container;
use App\Core\Request;
use App\Core\Router;
use App\Middleware\SecurityHeaders;

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Built-in PHP server: serve existing static files directly.
if (PHP_SAPI === 'cli-server' && $requestPath !== '/' && is_file(__DIR__ . $requestPath)) {
    return false;
}

require __DIR__ . '/../app/bootstrap.php';

$container = new Container();
$request = Request::capture((string) config('app.base_path', ''));
$container->instance(Request::class, $request);

$router = new Router($container);

require base_path('routes/web.php');
require base_path('routes/api.php');

$response = $router->dispatch($request);
$response = (new SecurityHeaders())->handle($request, static fn () => $response);
$response->send();
