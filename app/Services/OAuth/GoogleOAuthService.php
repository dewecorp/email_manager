<?php

declare(strict_types=1);

namespace App\Services\OAuth;

use App\Core\Logger;
use App\Security\CredentialCipher;

final class GoogleOAuthService
{
    private const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    private const REVOKE_ENDPOINT = 'https://oauth2.googleapis.com/revoke';
    private const USERINFO_ENDPOINT = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function __construct(
        private readonly StateStore $states,
        private readonly CredentialCipher $cipher,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->clientId() !== ''
            && $this->clientSecret() !== ''
            && $this->redirectUri() !== '';
    }

    public function start(
        int $userId,
        string $intent = 'add_account',
        ?int $targetAccountId = null,
        string $redirectAfter = '/accounts',
    ): string {
        if (!$this->isConfigured()) {
            throw new OAuthException(
                'Google OAuth belum dikonfigurasi. Isi GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, dan GOOGLE_REDIRECT_URI di .env.',
                'oauth_not_configured',
            );
        }

        $stateBundle = $this->states->create($userId, $intent, $targetAccountId, $redirectAfter);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $stateBundle['verifier'], true)), '+/', '-_'), '=');

        $params = [
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', (array) config('google.scopes', [])),
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent',
            'state' => $stateBundle['state'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];

        return self::AUTH_ENDPOINT . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{access_token: string, refresh_token: ?string, expires_in: int, scope: ?string, token_type: string} */
    public function exchangeCode(string $code, string $verifier): array
    {
        return $this->tokenRequest([
            'code' => $code,
            'code_verifier' => $verifier,
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
    }

    /** @return array{access_token: string, refresh_token: ?string, expires_in: int, scope: ?string, token_type: string} */
    public function refreshToken(string $refreshToken): array
    {
        return $this->tokenRequest([
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);
    }

    /** @return array<string, mixed> */
    public function fetchUserInfo(string $accessToken): array
    {
        [$status, $body] = $this->http(self::USERINFO_ENDPOINT, 'GET', null, [
            'Authorization: Bearer ' . $accessToken,
        ]);

        $data = json_decode($body, true);

        if ($status !== 200 || !is_array($data) || empty($data['sub']) || empty($data['email'])) {
            Logger::error('Google userinfo gagal', ['status' => $status]);
            throw new OAuthException('Gagal mengambil profil Google. Coba lagi.', 'userinfo_failed');
        }

        return $data;
    }

    public function revoke(string $token): bool
    {
        [$status] = $this->http(self::REVOKE_ENDPOINT, 'POST', http_build_query(['token' => $token]), [
            'Content-Type: application/x-www-form-urlencoded',
        ]);

        return $status >= 200 && $status < 300;
    }

    /**
     * @param array<string, string> $payload
     * @return array{access_token: string, refresh_token: ?string, expires_in: int, scope: ?string, token_type: string}
     */
    private function tokenRequest(array $payload): array
    {
        if (!$this->isConfigured()) {
            throw new OAuthException('Google OAuth belum dikonfigurasi.', 'oauth_not_configured');
        }

        $payload['client_id'] = $this->clientId();
        $payload['client_secret'] = $this->clientSecret();

        [$status, $body] = $this->http(self::TOKEN_ENDPOINT, 'POST', http_build_query($payload), [
            'Content-Type: application/x-www-form-urlencoded',
        ]);

        $data = json_decode($body, true);

        if ($status !== 200 || !is_array($data) || empty($data['access_token'])) {
            $error = is_array($data) ? (string) ($data['error'] ?? '') : '';
            $description = is_array($data) ? (string) ($data['error_description'] ?? '') : '';

            Logger::error('Google token request gagal', [
                'status' => $status,
                'error' => $error,
                'description' => $description,
            ]);

            $isInvalidGrant = in_array($error, ['invalid_grant', 'invalid_token'], true);

            $message = match ($error) {
                'invalid_grant', 'invalid_token' => 'Kode otorisasi atau refresh token tidak valid atau sudah kedaluwarsa. Ulangi proses hubungkan akun.',
                'invalid_client', 'unauthorized_client' => 'Google menolak Client ID/secret. Periksa GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET di .env.',
                'redirect_uri_mismatch' => 'Redirect URI tidak cocok dengan yang terdaftar di Google Cloud Console. Periksa GOOGLE_REDIRECT_URI.',
                'invalid_request' => 'Permintaan token tidak valid'
                    . ($description !== '' ? ': ' . mb_substr($description, 0, 200) : '. Coba lagi.'),
                'invalid_scope' => 'Scope Gmail yang diminta tidak diizinkan pada OAuth consent screen.',
                default => 'Google menolak permintaan token. Coba lagi beberapa saat.',
            };

            throw new OAuthException(
                $message,
                $isInvalidGrant ? 'invalid_grant' : 'token_request_failed',
                $isInvalidGrant,
            );
        }

        return [
            'access_token' => (string) $data['access_token'],
            'refresh_token' => isset($data['refresh_token']) && $data['refresh_token'] !== '' ? (string) $data['refresh_token'] : null,
            'expires_in' => (int) ($data['expires_in'] ?? 3600),
            'scope' => isset($data['scope']) ? (string) $data['scope'] : null,
            'token_type' => (string) ($data['token_type'] ?? 'Bearer'),
        ];
    }

    /** @param array<int, string> $headers @return array{0: int, 1: string} */
    private function http(string $url, string $method, ?string $body, array $headers = []): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new OAuthException('Tidak dapat memulai koneksi ke Google.', 'curl_failed');
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            Logger::error('Google HTTP error', ['url' => parse_url($url, PHP_URL_HOST), 'error' => $error]);
            throw new OAuthException('Koneksi ke Google gagal. Periksa jaringan lalu coba lagi.', 'network_error');
        }

        return [$status, (string) $response];
    }

    private function clientId(): string
    {
        return trim((string) config('google.client_id', ''));
    }

    private function clientSecret(): string
    {
        return trim((string) config('google.client_secret', ''));
    }

    private function redirectUri(): string
    {
        return trim((string) config('google.redirect_uri', ''));
    }
}
