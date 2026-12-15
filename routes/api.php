<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\CategoryController;
use App\Controllers\BackupController;
use App\Controllers\DriveController;
use App\Controllers\HealthController;
use App\Controllers\LabelController;
use App\Controllers\MessageController;
use App\Controllers\NotificationController;
use App\Controllers\SettingsController;
use App\Controllers\SyncController;
use App\Controllers\UpdateController;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;

/** @var Router $router */

$router->get('/api/v1/health', [HealthController::class, 'index']);

// Authentication
$router->post('/api/v1/auth/login', [AuthController::class, 'login'], [CsrfMiddleware::class]);
$router->post('/api/v1/auth/logout', [AuthController::class, 'logout'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/auth/logout-all', [AuthController::class, 'logoutAll'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->get('/api/v1/auth/me', [AuthController::class, 'me'], [AuthMiddleware::class]);

// Accounts
$router->get('/api/v1/accounts', [AccountController::class, 'listJson'], [AuthMiddleware::class]);
$router->get('/api/v1/accounts/status', [AccountController::class, 'statuses'], [AuthMiddleware::class]);
$router->post('/api/v1/accounts/oauth/start', [AccountController::class, 'startOAuth'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/accounts/reorder', [AccountController::class, 'reorder'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->patch('/api/v1/accounts/{id}', [AccountController::class, 'update'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->delete('/api/v1/accounts/{id}', [AccountController::class, 'destroy'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/accounts/{id}/default', [AccountController::class, 'setDefault'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/accounts/{id}/reconnect', [AccountController::class, 'reconnect'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/accounts/{id}/disconnect', [AccountController::class, 'disconnect'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Categories
$router->get('/api/v1/categories', [CategoryController::class, 'index'], [AuthMiddleware::class]);
$router->post('/api/v1/categories', [CategoryController::class, 'store'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->patch('/api/v1/categories/{id}', [CategoryController::class, 'update'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->delete('/api/v1/categories/{id}', [CategoryController::class, 'destroy'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Messages / inbox
$router->get('/api/v1/messages', [MessageController::class, 'index'], [AuthMiddleware::class]);
$router->post('/api/v1/messages/send', [MessageController::class, 'send'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/messages/bulk', [MessageController::class, 'bulk'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/messages/{accountId}/{messageId}/action', [MessageController::class, 'action'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/messages/{accountId}/{messageId}/modify', [MessageController::class, 'modify'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->get('/api/v1/messages/{accountId}/{messageId}', [MessageController::class, 'show'], [AuthMiddleware::class]);
$router->get('/api/v1/attachments/{accountId}/{messageId}/{attachmentId}', [MessageController::class, 'attachment'], [AuthMiddleware::class]);

// Drive manager
$router->get('/api/v1/drive/overview', [DriveController::class, 'overview'], [AuthMiddleware::class]);
$router->get('/api/v1/drive/files', [DriveController::class, 'index'], [AuthMiddleware::class]);
$router->post('/api/v1/drive/sync', [DriveController::class, 'sync'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/drive/folders', [DriveController::class, 'folder'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/drive/upload', [DriveController::class, 'upload'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/drive/bulk', [DriveController::class, 'bulk'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->get('/api/v1/drive/files/{accountId}/{fileId}/download', [DriveController::class, 'download'], [AuthMiddleware::class]);
$router->get('/api/v1/drive/files/{accountId}/{fileId}/preview', [DriveController::class, 'preview'], [AuthMiddleware::class]);
$router->get('/api/v1/drive/files/{accountId}/{fileId}', [DriveController::class, 'show'], [AuthMiddleware::class]);
$router->post('/api/v1/drive/files/{accountId}/{fileId}/copy', [DriveController::class, 'copy'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/drive/files/{accountId}/{fileId}/action', [DriveController::class, 'action'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->get('/api/v1/drive/accounts/{accountId}/quota', [DriveController::class, 'quota'], [AuthMiddleware::class]);

// Labels
$router->get('/api/v1/labels/{accountId}', [LabelController::class, 'index'], [AuthMiddleware::class]);$router->post('/api/v1/labels/{accountId}', [LabelController::class, 'store'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->patch('/api/v1/labels/{accountId}/{labelId}', [LabelController::class, 'update'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->delete('/api/v1/labels/{accountId}/{labelId}', [LabelController::class, 'destroy'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Backup
$router->post('/api/v1/backup/create', [BackupController::class, 'create'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/backup/restore', [BackupController::class, 'restore'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->get('/api/v1/sync/status', [SyncController::class, 'status'], [AuthMiddleware::class]);
$router->get('/api/v1/sync/history', [SyncController::class, 'history'], [AuthMiddleware::class]);
$router->post('/api/v1/sync/run', [SyncController::class, 'run'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/accounts/{id}/sync', [SyncController::class, 'account'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Settings
$router->patch('/api/v1/settings/profile', [SettingsController::class, 'updateProfile'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/settings/password', [SettingsController::class, 'changePassword'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/settings/google-oauth', [SettingsController::class, 'updateOAuthCredentials'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->delete('/api/v1/settings/google-oauth', [SettingsController::class, 'resetOAuthCredentials'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->patch('/api/v1/settings/accounts/{id}', [SettingsController::class, 'updateAccount'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/settings/sessions/revoke-others', [SettingsController::class, 'revokeOtherSessions'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->delete('/api/v1/settings/sessions/{id}', [SettingsController::class, 'revokeSession'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Application update (tarik rilis terbaru)
$router->post('/api/v1/update/run', [UpdateController::class, 'run'], [AuthMiddleware::class, CsrfMiddleware::class]);

// Notifications
$router->get('/api/v1/notifications', [NotificationController::class, 'index'], [AuthMiddleware::class]);
$router->post('/api/v1/notifications/read', [NotificationController::class, 'read'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post('/api/v1/notifications/{id}/read', [NotificationController::class, 'read'], [AuthMiddleware::class, CsrfMiddleware::class]);
