<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

use App\Core\Config;
use App\Core\ErrorHandler;
use App\Security\SessionManager;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(BASE_PATH);
$dotenv->safeLoad();

Config::load(BASE_PATH . '/config');

date_default_timezone_set((string) config('app.timezone', 'UTC'));

ErrorHandler::register((bool) config('app.debug', false));

$appKey = base64_decode((string) config('app.key', ''), true);
if ($appKey === false || strlen($appKey) !== 32) {
    throw new RuntimeException('APP_KEY tidak valid. Harus base64 dari 32 byte acak (generate: php -r "echo base64_encode(random_bytes(32));").');
}

if (PHP_SAPI !== 'cli') {
    SessionManager::start();
}
