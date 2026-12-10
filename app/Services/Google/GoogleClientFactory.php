<?php

declare(strict_types=1);

namespace App\Services\Google;

use App\Services\AccountService;
use App\Services\OAuth\OAuthException;
use App\Services\OAuth\TokenService;
use Google\Client;

final class GoogleClientFactory
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly TokenService $tokens,
    ) {
    }

    public function forAccount(int $userId, int $accountId): Client
    {
        $account = $this->accounts->findForUser($userId, $accountId);

        if ($account === null) {
            throw new OAuthException('Akun tidak ditemukan.', 'account_not_found');
        }

        $accessToken = $this->tokens->getValidAccessToken($account);

        $client = new Client();
        $client->setAccessToken([
            'access_token' => $accessToken,
            'expires_in' => 3600,
            'created' => time(),
        ]);

        if ($client->isAccessTokenExpired()) {
            throw new OAuthException('Access token tidak valid.', 'invalid_access_token', true);
        }

        return $client;
    }
}
