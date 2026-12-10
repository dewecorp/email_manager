<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\SessionManager;
use PDO;

final class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = SessionManager::user();
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total_accounts,
                COALESCE(SUM(is_active = 1 AND connection_status = 'connected'), 0) AS active_accounts,
                COALESCE(SUM(connection_status = 'needs_reauth'), 0) AS needs_reauth,
                MAX(last_sync_at) AS last_sync_at
             FROM google_accounts WHERE user_id = ?"
        );
        $stmt->execute([(int) $user['id']]);
        $accountsStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $pdo->prepare(
            'SELECT
                COALESCE(SUM(ec.is_unread = 1), 0) AS unread_total,
                COALESCE(SUM(ec.is_unread = 1 AND ec.internal_date >= CURDATE()), 0) AS unread_today
             FROM email_cache ec
             INNER JOIN google_accounts ga ON ga.id = ec.google_account_id
             WHERE ga.user_id = ?'
        );
        $stmt->execute([(int) $user['id']]);
        $mailStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $pdo->prepare(
            'SELECT ga.id, ga.email, ga.display_name, ga.nickname, ga.avatar_url, ga.connection_status,
                    ga.is_active, ga.is_default, ga.last_sync_at, ac.name AS category_name, ac.color AS category_color,
                    (SELECT COUNT(*) FROM email_cache ec WHERE ec.google_account_id = ga.id AND ec.is_unread = 1) AS unread_count
             FROM google_accounts ga
             LEFT JOIN account_categories ac ON ac.id = ga.category_id
             WHERE ga.user_id = ?
             ORDER BY ga.is_default DESC, ga.sort_order ASC, ga.id ASC
             LIMIT 50'
        );
        $stmt->execute([(int) $user['id']]);
        $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return View::render('dashboard/index', [
            'pageTitle' => 'Dashboard',
            'activeNav' => 'dashboard',
            'stats' => [
                'total_accounts' => (int) ($accountsStats['total_accounts'] ?? 0),
                'active_accounts' => (int) ($accountsStats['active_accounts'] ?? 0),
                'needs_reauth' => (int) ($accountsStats['needs_reauth'] ?? 0),
                'unread_total' => (int) ($mailStats['unread_total'] ?? 0),
                'unread_today' => (int) ($mailStats['unread_today'] ?? 0),
                'last_sync_at' => $accountsStats['last_sync_at'] ?? null,
            ],
            'accounts' => $accounts,
        ]);
    }
}
