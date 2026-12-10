<?php

declare(strict_types=1);

namespace App\Security;

use RuntimeException;

/**
 * AES-256-GCM credential encryption.
 *
 * Blob layout: [1 byte version][12 bytes nonce][16 bytes tag][ciphertext]
 * The AAD binds ciphertext to account/user/key version so blobs cannot be
 * moved between rows.
 */
final class CredentialCipher
{
    private const VERSION = 1;
    private const CIPHER = 'aes-256-gcm';

    private string $key;

    public function __construct()
    {
        $encoded = (string) config('app.key', '');
        $raw = base64_decode($encoded, true);

        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException('APP_KEY tidak valid. Harus base64 dari 32 byte acak.');
        }

        $this->key = $raw;
    }

    public static function aad(int $accountId, int $userId, int $keyVersion = self::VERSION): string
    {
        return sprintf('em:v%d:account:%d:user:%d', $keyVersion, $accountId, $userId);
    }

    public function encrypt(string $plaintext, string $aad): string
    {
        $nonce = random_bytes(12);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $aad,
            16,
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Enkripsi kredensial gagal.');
        }

        return chr(self::VERSION) . $nonce . $tag . $ciphertext;
    }

    public function decrypt(string $blob, string $aad): string
    {
        if (strlen($blob) < 1 + 12 + 16) {
            throw new RuntimeException('Data kredensial tidak valid.');
        }

        $version = ord($blob[0]);
        if ($version !== self::VERSION) {
            throw new RuntimeException('Versi enkripsi tidak didukung.');
        }

        $nonce = substr($blob, 1, 12);
        $tag = substr($blob, 13, 16);
        $ciphertext = substr($blob, 29);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $aad,
        );

        if ($plaintext === false) {
            throw new RuntimeException('Dekripsi kredensial gagal. Kunci atau data berubah.');
        }

        return $plaintext;
    }
}
