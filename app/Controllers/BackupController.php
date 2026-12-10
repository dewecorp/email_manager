<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\Backup\BackupService;
use Throwable;

final class BackupController extends Controller
{
    public function index(Request $request): Response
    {
        return View::render('backup/index', [
            'pageTitle' => 'Backup & Restore',
            'activeNav' => 'backup',
            'pageScripts' => ['assets/js/backup.js'],
        ]);
    }

    public function create(Request $request): Response
    {
        $password = (string) $request->input('password', '');
        $includeCredentials = filter_var($request->input('include_credentials', true), FILTER_VALIDATE_BOOL);

        if (mb_strlen($password) < 6) {
            return $this->fail('invalid_password', 'Password backup minimal 6 karakter.', 422);
        }

        try {
            $result = BackupService::create((int) auth_user()['id'], $password, $includeCredentials);
        } catch (Throwable $e) {
            return $this->fail('backup_failed', $e->getMessage(), 500);
        }

        $path = $result['path'];
        if (!is_file($path)) {
            return $this->fail('backup_failed', 'Gagal menghasilkan file backup.', 500);
        }

        $content = file_get_contents($path);
        @unlink($path);

        if ($content === false) {
            return $this->fail('backup_failed', 'Gagal membaca file backup.', 500);
        }

        return new Response($content, 200, [
            'Content-Type' => 'application/zip',
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function restore(Request $request): Response
    {
        $password = (string) $request->input('password', '');
        $files = $request->files();
        $fileField = $files['backup_file'] ?? null;

        if ($password === '') {
            return $this->fail('invalid_password', 'Password backup wajib diisi.', 422);
        }

        if (!is_array($fileField) || empty($fileField['tmp_name']) || (int) $fileField['error'] !== UPLOAD_ERR_OK) {
            return $this->fail('invalid_file', 'File backup tidak valid atau gagal diunggah.', 422);
        }

        $tmp = (string) $fileField['tmp_name'];
        if (!is_file($tmp)) {
            return $this->fail('invalid_file', 'File sementara backup tidak ditemukan.', 422);
        }

        try {
            $result = BackupService::restore((int) auth_user()['id'], $tmp, $password);
        } catch (Throwable $e) {
            return $this->fail('restore_failed', $e->getMessage(), 422);
        } finally {
            @unlink($tmp);
        }

        return $this->ok([
            'message' => sprintf('Berhasil memulihkan %d akun Gmail dan %d kredensial.', $result['accounts'], $result['credentials']),
            'summary' => $result,
        ]);
    }
}
