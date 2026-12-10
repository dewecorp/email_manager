<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Container;
use App\Core\Database;
use App\Services\Drive\DriveSyncService;

$options = getopt('', ['account::', 'user::', 'full', 'help']);

if (isset($options['help'])) {
    echo "Usage: php bin/drive-sync.php [--account=ID] [--user=ID] [--full]\n";
    echo "  --account=ID  Sinkronkan satu akun Google tertentu\n";
    echo "  --user=ID     Sinkronkan semua akun Drive milik user tertentu\n";
    echo "  --full        Paksa full sync (abaikan page token)\n";
    exit(0);
}

$forceFull = isset($options['full']);
$sync = (new Container())->get(DriveSyncService::class);

try {
    if (isset($options['account'])) {
        $results = [$sync->syncById((int) $options['account'], $forceFull)];
    } elseif (isset($options['user'])) {
        $results = $sync->syncUser((int) $options['user'], $forceFull);
    } else {
        $results = $sync->syncAllConnected($forceFull);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Drive sync gagal: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

if ($results === []) {
    echo 'Tidak ada akun Drive yang disinkronkan.' . PHP_EOL;
    exit(0);
}

$failed = 0;

foreach ($results as $result) {
    printf(
        "[%s] akun #%d: %s (%d file, %d dihapus)\n",
        strtoupper((string) $result['status']),
        $result['account_id'],
        $result['message'],
        $result['fetched'],
        $result['removed'],
    );

    if ($result['status'] === 'failed') {
        $failed++;
    }
}

exit($failed > 0 ? 1 : 0);
