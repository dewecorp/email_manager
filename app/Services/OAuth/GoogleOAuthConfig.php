<?php

declare(strict_types=1);

namespace App\Services\OAuth;

use App\Core\Logger;
use App\Security\CredentialCipher;
use RuntimeException;

/**
 * Kredensial Google OAuth yang bisa diatur dari dashboard.
 *
 * Nilai disimpan di storage/config/google_oauth.json (folder storage ikut
 * dilindungi saat update aplikasi). Client secret dienkripsi AES-256-GCM
 * memakai APP_KEY. Bila file belum ada atau suatu nilai kosong, nilai dari
 * .env (config/google.php) tetap dipakai sebagai fallback.
 */
final class GoogleOAuthConfig
{
    private const VERSION = 1;
    private const AAD = 'em:v1:app:google_oauth';

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    private bool $loaded = false;

    public function __construct(private readonly CredentialCipher $cipher)
    {
    }

    /**
     * @return array{client_id: string, client_secret: string, redirect_uri: string, source: string, updated_at: ?string}
     */
    public function values(): array
    {
        $stored = $this->stored();
        $env = (array) config('google', []);

        $clientId = trim((string) ($stored['client_id'] ?? ''));
        $storedSecret = $this->decryptStoredSecret($stored);
        $secret = $storedSecret;
        $redirect = rtrim(trim((string) ($stored['redirect_uri'] ?? '')), '/');

        if ($clientId === '') {
            $clientId = trim((string) ($env['client_id'] ?? ''));
        }

        if ($secret === '') {
            $secret = trim((string) ($env['client_secret'] ?? ''));
        }

        if ($redirect === '') {
            $redirect = rtrim(trim((string) ($env['redirect_uri'] ?? '')), '/');
        }

        if ($redirect === '') {
            $redirect = $this->defaultRedirectUri();
        }

        $source = 'environment';
        if (trim((string) ($stored['client_id'] ?? '')) !== '' || trim((string) ($stored['redirect_uri'] ?? '')) !== '' || $storedSecret !== '') {
            $source = 'dashboard';
        }

        return [
            'client_id' => $clientId,
            'client_secret' => $secret,
            'redirect_uri' => $redirect,
            'source' => $source,
            'updated_at' => isset($stored['updated_at']) ? (string) $stored['updated_at'] : null,
        ];
    }

    public function isConfigured(): bool
    {
        $values = $this->values();

        return $values['client_id'] !== ''
            && $values['client_secret'] !== ''
            && $values['redirect_uri'] !== '';
    }

    public function clientId(): string
    {
        return $this->values()['client_id'];
    }

    public function clientSecret(): string
    {
        return $this->values()['client_secret'];
    }

    public function redirectUri(): string
    {
        $redirect = rtrim(trim((string) ($this->stored()['redirect_uri'] ?? '')), '/');

        if ($redirect !== '') {
            return $redirect;
        }

        $redirect = rtrim(trim((string) config('google.redirect_uri', '')), '/');

        return $redirect !== '' ? $redirect : $this->defaultRedirectUri();
    }

    public function defaultRedirectUri(): string
    {
        $base = rtrim((string) config('app.url', ''), '/');

        if ($base !== '' && filter_var($base, FILTER_VALIDATE_URL) !== false) {
            return $base . '/oauth/google/callback';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $input
     * @return array{values: array<string, mixed>, secret_changed: bool}
     */
    public function save(array $input): array
    {
        $current = $this->stored();
        $currentSecret = $this->decryptStoredSecret($current);

        $clientId = trim((string) ($input['client_id'] ?? ''));
        $inputSecret = trim((string) ($input['client_secret'] ?? ''));
        $redirect = rtrim(trim((string) ($input['redirect_uri'] ?? '')), '/');
        $clearSecret = filter_var($input['clear_secret'] ?? false, FILTER_VALIDATE_BOOL);

        if ($redirect === '') {
            $redirect = $this->defaultRedirectUri();
        }

        $keepExistingSecret = false;

        if ($clearSecret) {
            $inputSecret = '';
        } elseif ($inputSecret === '' && $currentSecret !== '') {
            // Kolom secret kosong berarti "pakai secret yang sudah tersimpan".
            $inputSecret = $currentSecret;
            $keepExistingSecret = true;
        }

        if ($inputSecret === '' && trim((string) config('google.client_secret', '')) === '') {
            throw new RuntimeException('Google Client Secret wajib diisi.', 422);
        }

        $this->validate($clientId, $inputSecret, $redirect);

        $data = [
            'version' => self::VERSION,
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($inputSecret !== '') {
            $data['client_secret_enc'] = $keepExistingSecret && isset($current['client_secret_enc'])
                ? (string) $current['client_secret_enc']
                : base64_encode($this->cipher->encrypt($inputSecret, self::AAD));
        }

        $this->write($data);
        $this->stored = null;
        $this->loaded = false;

        return [
            'values' => $this->values(),
            'secret_changed' => $clearSecret || trim((string) ($input['client_secret'] ?? '')) !== '',
        ];
    }

    public function reset(): void
    {
        $path = $this->path();

        if (!is_file($path)) {
            return;
        }

        if (!@unlink($path)) {
            throw new RuntimeException('Gagal menghapus kredensial Google OAuth dari dashboard.', 500);
        }

        $this->stored = null;
        $this->loaded = false;
    }

    public function hasStoredCredentials(): bool
    {
        $stored = $this->stored();

        return trim((string) ($stored['client_id'] ?? '')) !== ''
            || trim((string) ($stored['redirect_uri'] ?? '')) !== ''
            || isset($stored['client_secret_enc']);
    }

    private function validate(string $clientId, string $secret, string $redirect): void
    {
        if ($clientId === '') {
            throw new RuntimeException('Google Client ID wajib diisi.', 422);
        }

        if (strlen($clientId) < 10 || strlen($clientId) > 255 || preg_match('/\s/', $clientId) === 1) {
            throw new RuntimeException('Format Google Client ID tidak valid.', 422);
        }

        if (preg_match('/^[A-Za-z0-9._-]+$/', $clientId) !== 1) {
            throw new RuntimeException('Google Client ID hanya boleh berisi huruf, angka, titik, garis bawah, dan strip.', 422);
        }

        if ($secret !== '') {
            if (strlen($secret) < 8 || strlen($secret) > 512 || preg_match('/\s/', $secret) === 1) {
                throw new RuntimeException('Format Google Client Secret tidak valid.', 422);
            }
        }

        $parts = parse_url($redirect);

        if ($redirect === '' || $parts === false || empty($parts['host'])) {
            throw new RuntimeException('Redirect URI harus berupa URL lengkap, misalnya https://domain-anda/oauth/google/callback.', 422);
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Redirect URI harus memakai http:// atau https://.', 422);
        }

        if (isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('Redirect URI tidak boleh mengandung query atau fragment.', 422);
        }

        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        if (!str_ends_with($path, '/oauth/google/callback')) {
            throw new RuntimeException('Redirect URI harus berakhir dengan /oauth/google/callback.', 422);
        }
    }

    private function path(): string
    {
        return storage_path('config/google_oauth.json');
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        if ($this->loaded) {
            return $this->stored ?? [];
        }

        $this->loaded = true;
        $path = $this->path();

        if (!is_file($path)) {
            return $this->stored = [];
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return $this->stored = [];
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            Logger::error('Konfigurasi Google OAuth di storage rusak dan diabaikan.');
            return $this->stored = [];
        }

        return $this->stored = $data;
    }

    /** @param array<string, mixed> $stored */
    private function decryptStoredSecret(array $stored): string
    {
        $encoded = $stored['client_secret_enc'] ?? null;

        if (!is_string($encoded) || $encoded === '') {
            return '';
        }

        $blob = base64_decode($encoded, true);
        if ($blob === false || $blob === '') {
            return '';
        }

        try {
            return trim($this->cipher->decrypt($blob, self::AAD));
        } catch (\Throwable $e) {
            Logger::error('Gagal dekripsi Google Client Secret dari dashboard.', ['error' => $e->getMessage()]);

            return '';
        }
    }

    /** @param array<string, mixed> $data */
    private function write(array $data): void
    {
        $path = $this->path();
        $dir = dirname($path);

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder penyimpanan kredensial OAuth tidak dapat dibuat.', 500);
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Gagal menyusun data kredensial OAuth.', 500);
        }

        $tmp = @tempnam($dir, '.google_oauth_');
        if ($tmp === false) {
            throw new RuntimeException('Gagal menulis kredensial OAuth ke penyimpanan.', 500);
        }

        if (@file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Gagal menyimpan kredensial OAuth. Periksa izin folder storage/config.', 500);
        }

        @chmod($path, 0600);
    }
}
