<?php

declare(strict_types=1);

namespace App\Core;

use Closure;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private readonly string $body = '',
        private readonly int $status = 200,
        private readonly array $headers = [],
        private readonly ?Closure $stream = null,
    ) {
    }

    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        return new self($body, $status, array_merge(['Content-Type' => 'text/html; charset=UTF-8'], $headers));
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self(
            $json === false ? '{"ok":false,"error":{"code":"encode_error","message":"Gagal membuat respons."}}' : $json,
            $status,
            array_merge([
                'Content-Type' => 'application/json; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ], $headers),
        );
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self('', $status, ['Location' => $url]);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    /**
     * Stream a large body (mis. file Drive) tanpa menampung seluruh isi di memori.
     *
     * @param callable(): void $writer
     * @param array<string, string> $headers
     */
    public static function stream(callable $writer, int $status = 200, array $headers = []): self
    {
        return new self('', $status, $headers, Closure::fromCallable($writer));
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->body, $this->status, array_merge($this->headers, [$name => $value]), $this->stream);
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }

        if ($this->stream instanceof Closure) {
            ($this->stream)();

            return;
        }

        echo $this->body;
    }
}
