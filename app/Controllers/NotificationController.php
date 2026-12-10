<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Gmail\NotificationService;

final class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = (int) auth_user()['id'];
        $limit = (int) $request->query('limit', 20);

        return $this->ok([
            'notifications' => NotificationService::listForUser($userId, $limit),
            'unread_count' => NotificationService::unreadCount($userId),
        ]);
    }

    public function read(Request $request, string $id = ''): Response
    {
        $userId = (int) auth_user()['id'];
        $notifId = $id !== '' && is_numeric($id) ? (int) $id : null;

        NotificationService::markAsRead($userId, $notifId);

        return $this->ok([
            'unread_count' => NotificationService::unreadCount($userId),
        ]);
    }
}
