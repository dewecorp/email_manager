<?php

declare(strict_types=1);

namespace App\Services\Drive;

use App\Services\Google\GoogleClientFactory;
use Google\Client;
use Google\Service\Drive;

final class DriveServiceFactory
{
    public function __construct(private readonly GoogleClientFactory $clients)
    {
    }

    public function forAccount(int $userId, int $accountId): Drive
    {
        return new Drive($this->clients->forAccount($userId, $accountId));
    }

    public function client(int $userId, int $accountId): Client
    {
        return $this->clients->forAccount($userId, $accountId);
    }
}
