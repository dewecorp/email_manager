<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    private ?array $jsonCache = null;

    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $server,
        private readonly array $cookies,
        private readonly string $rawBody = '',
        private readonly array $post = [],
        private readonly array $files = [],
    ) {
    }

    public static function capture(string $basePath = ''): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';

        $basePath = trim($basePath, '/');
        if ($basePath !== '' && str_starts_with($path, '/' . $basePath)) {
            $path = substr($path, strlen($basePath) + 1) ?: '/';
        }

        return new self(
            $method,
            '/' . trim($path, '/'),
            $_GET,
            $_SERVER,
            $_COOKIE,
            (string) file_get_contents('php://input'),
            $_POST,
            $_FILES,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }

    public function wantsJson(): bool
    {
        return $this->isApi()
            || str_contains((string) $this->header('Accept', ''), 'application/json');
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_merge($this->query, $this->json());
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $body = $this->json();

        if (array_key_exists($key, $body)) {
            return $body[$key];
        }

        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }

        return $this->query[$key] ?? $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function files(): array
    {
        return $this->files;
    }

    /** @return array<string, mixed> */
    public function postAll(): array
    {
        return $this->post;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->jsonCache !== null) {
            return $this->jsonCache;
        }

        $contentType = (string) $this->header('Content-Type', '');

        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode($this->rawBody, true);
            return $this->jsonCache = is_array($decoded) ? $decoded : [];
        }

        if ($this->rawBody !== '') {
            parse_str($this->rawBody, $parsed);
            return $this->jsonCache = is_array($parsed) ? $parsed : [];
        }

        return $this->jsonCache = [];
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        if (isset($this->server[$key])) {
            return (string) $this->server[$key];
        }

        if ($name === 'Content-Type' && isset($this->server['CONTENT_TYPE'])) {
            return (string) $this->server['CONTENT_TYPE'];
        }

        return $default;
    }

    public function ip(): string
    {
        $forwarded = $this->header('X-Forwarded-For');
        if ($forwarded !== null && $forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }

        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return mb_substr((string) ($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function isSecure(): bool
    {
        return (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off')
            || $this->header('X-Forwarded-Proto') === 'https';
    }

    public function cookie(string $name, ?string $default = null): ?string
    {
        return $this->cookies[$name] ?? $default;
    }
}
