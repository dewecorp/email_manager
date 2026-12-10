<?php

declare(strict_types=1);

namespace App\Services\Drive;

use RuntimeException;

final class DriveException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 502,
        public readonly bool $needsReauth = false,
    ) {
        parent::__construct($message);
    }
}
