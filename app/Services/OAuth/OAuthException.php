<?php

declare(strict_types=1);

namespace App\Services\OAuth;

use RuntimeException;

final class OAuthException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'oauth_error',
        public readonly bool $needsReauth = false,
    ) {
        parent::__construct($message);
    }
}
