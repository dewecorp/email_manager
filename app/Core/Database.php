<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $config = (array) config('database.connections.mysql', []);

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'] ?? '127.0.0.1',
            (int) ($config['port'] ?? 3306),
            $config['database'] ?? 'email_manager',
        );

        try {
            self::$connection = new PDO($dsn, (string) ($config['username'] ?? ''), (string) ($config['password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $e) {
            $message = $e->getMessage();

            if (str_contains(strtolower($message), 'could not find driver')) {
                $available = implode(', ', PDO::getAvailableDrivers());
                $message .= ' Ekstensi PHP pdo_mysql belum aktif di server ini'
                    . ($available !== '' ? ' (driver tersedia: ' . $available . ')' : '')
                    . '. Aktifkan ekstensi pdo_mysql pada konfigurasi PHP hosting.';
            }

            throw new PDOException('Koneksi database gagal: ' . $message, (int) $e->getCode(), $e);
        }

        return self::$connection;
    }

    public static function reset(): void
    {
        self::$connection = null;
    }
}
