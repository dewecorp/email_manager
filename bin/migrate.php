<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$config = (array) config('database.connections.mysql', []);
$database = (string) ($config['database'] ?? 'email_manager');

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO(
        sprintf(
            'mysql:host=%s;port=%d;charset=utf8mb4',
            (string) ($config['host'] ?? '127.0.0.1'),
            (int) ($config['port'] ?? 3306),
        ),
        (string) ($config['username'] ?? ''),
        (string) ($config['password'] ?? ''),
        $options,
    );

    $pdo->exec(sprintf(
        'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
        str_replace('`', '', $database),
    ));
    $pdo->exec(sprintf('USE `%s`', str_replace('`', '', $database)));

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(50) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB'
    );

    $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

    $files = glob(base_path('database/migrations') . '/*.sql') ?: [];
    sort($files);

    $ran = 0;
    foreach ($files as $file) {
        $version = basename($file);

        if (in_array($version, $applied, true)) {
            continue;
        }

        $sql = (string) file_get_contents($file);
        $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];

        try {
            foreach ($statements as $statement) {
                $statement = trim((string) preg_replace('/^\s*--.*$/m', '', $statement));
                if ($statement === '') {
                    continue;
                }
                $pdo->exec($statement);
            }
            $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)')->execute([$version]);
        } catch (Throwable $e) {
            fwrite(STDERR, "Migrasi gagal pada {$version}: {$e->getMessage()}\n");
            exit(1);
        }

        echo "Migrated: {$version}\n";
        $ran++;
    }

    Database::reset();

    echo $ran === 0 ? "Tidak ada migrasi baru.\n" : "Selesai. {$ran} migrasi diterapkan.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal menyiapkan database: ' . $e->getMessage() . "\n");
    exit(1);
}
