<?php

declare(strict_types=1);

namespace App\Core;

use Closure;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: callable|array, middleware: array<int, class-string>}> */
    private array $routes = [];

    public function __construct(private readonly Container $container)
    {
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function get(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function post(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function patch(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('PATCH', $path, $handler, $middleware);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function delete(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    private function add(string $method, string $path, callable|array $handler, array $middleware): void
    {
        $pattern = preg_replace(
            '#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#',
            '(?P<$1>[^/]+)',
            '/' . trim($path, '/'),
        );

        $this->routes[] = [
            'method' => $method,
            'pattern' => '#^' . $pattern . '$#',
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method()) {
                continue;
            }

            if (!preg_match($route['pattern'], $request->path(), $matches)) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            return $this->run($request, $route['middleware'], $route['handler'], $params);
        }

        return $request->isApi()
            ? Response::json(['ok' => false, 'error' => ['code' => 'not_found', 'message' => 'Endpoint tidak ditemukan.']], 404)
            : Response::html(
                View::capture('errors/404', ['pageTitle' => 'Halaman tidak ditemukan']),
                404,
            );
    }

    /**
     * @param array<int, class-string> $middleware
     * @param callable|array{0: class-string, 1: string} $handler
     * @param array<string, string> $params
     */
    private function run(Request $request, array $middleware, callable|array $handler, array $params): Response
    {
        $core = fn (Request $req): Response => $this->container->call($handler, array_merge($params, ['request' => $req]));

        $pipeline = array_reduce(
            array_reverse($middleware),
            function (Closure $next, string $middlewareClass): Closure {
                return function (Request $request) use ($next, $middlewareClass): Response {
                    /** @var object $instance */
                    $instance = $this->container->get($middlewareClass);
                    return $instance->handle($request, $next);
                };
            },
            $core,
        );

        return $pipeline($request);
    }
}
