<?php

declare(strict_types=1);

namespace App\Services\Gmail;

use App\Services\Google\GoogleClientFactory;
use Google\Service\Gmail;

final class GmailServiceFactory
{
    public function __construct(private readonly GoogleClientFactory $clients)
    {
    }

    public function forAccount(int $userId, int $accountId): Gmail
    {
        return new Gmail($this->clients->forAccount($userId, $accountId));
    }
}
