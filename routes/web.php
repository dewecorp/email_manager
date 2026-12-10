<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\AuthManagerController;
use App\Controllers\BackupController;
use App\Controllers\DashboardController;
use App\Controllers\DrivePageController;
use App\Controllers\InboxController;
use App\Controllers\OAuthController;
use App\Controllers\SearchController;
use App\Controllers\SettingsController;
use App\Controllers\SyncPageController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\AuthMiddleware;

/** @var Router $router */

$router->get('/login', [AuthController::class, 'showLogin']);

$router->get('/', static fn () => Response::redirect(url('/dashboard')), [AuthMiddleware::class]);

$router->get('/dashboard', [DashboardController::class, 'index'], [AuthMiddleware::class]);
$router->get('/inbox', [InboxController::class, 'index'], [AuthMiddleware::class]);
$router->get('/drive', [DrivePageController::class, 'index'], [AuthMiddleware::class]);
$router->get('/search', [SearchController::class, 'index'], [AuthMiddleware::class]);
$router->get('/sync', [SyncPageController::class, 'index'], [AuthMiddleware::class]);
$router->get('/accounts', [AccountController::class, 'index'], [AuthMiddleware::class]);
$router->get('/auth-manager', [AuthManagerController::class, 'index'], [AuthMiddleware::class]);
$router->get('/oauth/google/callback', [OAuthController::class, 'callback'], [AuthMiddleware::class]);

$router->get('/backup', [BackupController::class, 'index'], [AuthMiddleware::class]);
$router->get('/settings', [SettingsController::class, 'index'], [AuthMiddleware::class]);
