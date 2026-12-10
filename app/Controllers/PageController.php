<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class PageController extends Controller
{
    private const PAGES = [
        'accounts' => [
            'title' => 'Akun Google',
            'heading' => 'Akun Google',
            'description' => 'Kelola semua akun Gmail yang terhubung ke aplikasi.',
            'phase' => 'Fase 2',
        ],
        'inbox' => [
            'title' => 'Unified Inbox',
            'heading' => 'Unified Inbox',
            'description' => 'Semua email dari seluruh akun dalam satu tampilan.',
            'phase' => 'Fase 3',
        ],
        'auth-manager' => [
            'title' => 'Authentication Manager',
            'heading' => 'Authentication Manager',
            'description' => 'Pantau status token, refresh token, dan autentikasi setiap akun.',
            'phase' => 'Fase 2',
        ],
        'sync' => [
            'title' => 'Sinkronisasi',
            'heading' => 'Sinkronisasi',
            'description' => 'Sinkronisasi manual dan otomatis beserta riwayatnya.',
            'phase' => 'Fase 4',
        ],
        'search' => [
            'title' => 'Pencarian Email',
            'heading' => 'Pencarian Email',
            'description' => 'Cari email lintas akun menggunakan Gmail API.',
            'phase' => 'Fase 4',
        ],
        'backup' => [
            'title' => 'Backup & Restore',
            'heading' => 'Backup & Restore',
            'description' => 'Amankan konfigurasi akun dan pulihkan setelah instal ulang.',
            'phase' => 'Fase 5',
        ],
        'settings' => [
            'title' => 'Pengaturan',
            'heading' => 'Pengaturan',
            'description' => 'Preferensi aplikasi, sinkronisasi, keamanan, dan OAuth.',
            'phase' => 'Fase 7',
        ],
    ];

    public function show(Request $request, string $page): Response
    {
        $data = self::PAGES[$page] ?? null;

        if ($data === null) {
            return View::render('errors/404', ['pageTitle' => 'Halaman tidak ditemukan'], 'layouts/auth');
        }

        return View::render('pages/placeholder', [
            'pageTitle' => $data['title'],
            'activeNav' => $page,
            'heading' => $data['heading'],
            'description' => $data['description'],
            'phase' => $data['phase'],
        ]);
    }
}
