<?php

declare(strict_types=1);

namespace App\Security;

use RuntimeException;

final class BackupCipher
{
    private const CIPHER = 'aes-256-gcm';
    private const SALT_LENGTH = 16;
    private const NONCE_LENGTH = 12;
    private const TAG_LENGTH = 16;
    private const OPS_LIMIT = 2;
    private const MEM_LIMIT = 33554432; // 32MB

    /** @return array{ciphertext: string, salt: string, nonce: string, tag: string} */
    public static function encrypt(string $plaintext, string $password): array
    {
        if (trim($password) === '') {
            throw new RuntimeException('Password backup wajib diisi.');
        }

        $salt = random_bytes(self::SALT_LENGTH);
        $nonce = random_bytes(self::NONCE_LENGTH);
        $key = self::deriveKey($password, $salt);

        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            '',
            self::TAG_LENGTH,
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Gagal mengenkripsi data backup.');
        }

        return [
            'ciphertext' => $ciphertext,
            'salt' => $salt,
            'nonce' => $nonce,
            'tag' => $tag,
        ];
    }

    public static function decrypt(string $ciphertext, string $password, string $salt, string $nonce, string $tag): string
    {
        if (trim($password) === '') {
            throw new RuntimeException('Password backup wajib diisi.');
        }

        $key = self::deriveKey($password, $salt);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
        );

        if ($plaintext === false) {
            throw new RuntimeException('Gagal mendekripsi backup. Password salah atau file rusak.');
        }

        return $plaintext;
    }

    private static function deriveKey(string $password, string $salt): string
    {
        if (function_exists('sodium_crypto_pwhash')) {
            return sodium_crypto_pwhash(
                32,
                $password,
                $salt,
                self::OPS_LIMIT,
                self::MEM_LIMIT,
                SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
            );
        }

        return hash_pbkdf2('sha256', $password, $salt, 100_000, 32, true);
    }
}
