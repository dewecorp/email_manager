<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Container;
use App\Services\Gmail\SyncService;

$options = getopt('', ['limit::', 'account::', 'help']);

if (isset($options['help'])) {
    echo "Usage: php bin/worker.php [--limit=20] [--account=ID]\n";
    echo "  --limit=N     Maksimum akun yang diproses (default 20)\n";
    echo "  --account=ID  Sinkronkan satu akun tertentu\n";
    exit(0);
}

$container = new Container();
$sync = $container->get(SyncService::class);

$limit = isset($options['limit']) ? max(1, (int) $options['limit']) : 20;

try {
    if (isset($options['account'])) {
        $results = [$sync->syncAccount((int) $options['account'], 'manual')];
    } else {
        $results = $sync->syncDueAccounts($limit);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Worker gagal: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

if ($results === []) {
    echo "Tidak ada akun yang perlu disinkronkan." . PHP_EOL;
    exit(0);
}

$failed = 0;
foreach ($results as $result) {
    printf(
        "[%s] akun #%d: %s (%d pesan)%s\n",
        strtoupper($result['status']),
        $result['account_id'],
        $result['message'],
        $result['fetched'],
        isset($result['deleted']) && $result['deleted'] > 0 ? ', ' . $result['deleted'] . ' dihapus' : '',
    );

    if ($result['status'] === 'failed') {
        $failed++;
    }
}

exit($failed > 0 ? 1 : 0);
