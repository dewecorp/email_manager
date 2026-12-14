<?php

declare(strict_types=1);

// File uji hanya untuk CLI; jangan pernah dieksekusi lewat browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Container;
use App\Core\Database;
use App\Services\Drive\DriveCache;
use App\Services\Drive\DriveFileMapper;
use App\Services\Drive\DriveSyncService;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\User;

$failures = 0;
$check = static function (bool $condition, string $name) use (&$failures): void {
    echo ($condition ? 'PASS' : 'FAIL') . "  {$name}\n";
    if (!$condition) {
        $failures++;
    }
};

// Mapper ---------------------------------------------------------------------
$raw = new DriveFile([
    'id' => 'file-abc-123',
    'name' => 'Laporan Tahunan.pdf',
    'mimeType' => 'application/pdf',
    'size' => '2048',
    'modifiedTime' => '2026-01-15T08:30:00.000Z',
    'createdTime' => '2026-01-01T10:00:00.000Z',
    'webViewLink' => 'https://drive.google.com/file/d/file-abc-123/view',
    'starred' => true,
    'shared' => true,
    'ownedByMe' => false,
    'trashed' => false,
]);
$raw->setParents(['root']);
$raw->setOwners([new User(['emailAddress' => 'owner@example.com'])]);

$normalized = DriveFileMapper::normalize($raw);
$check($normalized['file_id'] === 'file-abc-123', 'Mapper menyimpan file_id');
$check($normalized['parent_id'] === 'root', 'Mapper mengambil parent pertama');
$check($normalized['size'] === 2048, 'Mapper mengubah ukuran jadi integer');
$check($normalized['owner_email'] === 'owner@example.com', 'Mapper mengambil email owner');
$check($normalized['is_starred'] === true, 'Mapper membaca starred');

$rootMapped = new DriveFile(['id' => 'file-root-child', 'name' => 'root child', 'mimeType' => 'application/pdf']);
$rootMapped->setParents(['ROOTID-ABC']);
$mapped = DriveFileMapper::normalize($rootMapped, 'ROOTID-ABC');
$check($mapped['parent_id'] === 'root', 'Mapper memetakan parent root asli ke "root"');
$check($normalized['parent_id'] === 'root', 'Mapper tetap memakai parent pendek apa adanya');

$check(DriveFileMapper::isFolder('application/vnd.google-apps.folder'), 'Deteksi folder Drive');
$check(!DriveFileMapper::isFolder('application/pdf'), 'File biasa bukan folder');
$check(DriveFileMapper::isGoogleNative('application/vnd.google-apps.document'), 'Deteksi Google Docs');
$check(
    DriveFileMapper::exportMime('application/vnd.google-apps.document', false)
        === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'Export Docs ke DOCX'
);
$check(DriveFileMapper::exportMime('application/vnd.google-apps.spreadsheet', true) === 'application/pdf', 'Pratinjau Sheet jadi PDF');
$check(DriveFileMapper::exportExtension('application/pdf') === 'pdf', 'Ekstensi export PDF');

// Scope ----------------------------------------------------------------------
$sync = (new Container())->get(DriveSyncService::class);
$check($sync->hasDriveScope('https://www.googleapis.com/auth/drive'), 'Scope drive penuh dikenali');
$check(!$sync->hasDriveScope('https://www.googleapis.com/auth/gmail.modify'), 'Scope Gmail saja tidak dianggap Drive');
$check(!$sync->hasDriveScope(null), 'Scope kosong tidak dianggap Drive');

// Cache ----------------------------------------------------------------------
$pdo = Database::connection();
$pdo->beginTransaction();

try {
    $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)')
        ->execute(['Drive User', 'drive@example.test', password_hash('x', PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO google_accounts (user_id, google_sub, email, display_name, connection_status) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, 'drive-sub', 'drive.acc@example.test', 'Akun Drive', 'connected']);
    $accountId = (int) $pdo->lastInsertId();

    $cache = new DriveCache();
    $folderId = 'folder-proyek-01';
    $cache->upsert($accountId, [
        'file_id' => $folderId,
        'parent_id' => 'root',
        'name' => 'Proyek',
        'mime_type' => DriveFileMapper::FOLDER_MIME,
        'modified_time' => '2026-01-10T09:00:00.000Z',
    ]);
    $cache->upsert($accountId, [
        'file_id' => 'file-laporan-01',
        'parent_id' => 'root',
        'name' => 'laporan.pdf',
        'mime_type' => 'application/pdf',
        'size' => 1024,
        'modified_time' => '2026-01-12T09:00:00.000Z',
    ]);
    $cache->upsert($accountId, [
        'file_id' => 'file-catatan-001',
        'parent_id' => $folderId,
        'name' => 'catatan.txt',
        'mime_type' => 'text/plain',
        'size' => 128,
        'modified_time' => '2026-01-13T09:00:00.000Z',
    ]);
    $cache->upsert($accountId, [
        'file_id' => 'file-sampah-0001',
        'parent_id' => 'root',
        'name' => 'sampah.zip',
        'mime_type' => 'application/zip',
        'is_trashed' => true,
    ]);
    $cache->upsert($accountId, [
        'file_id' => 'file-bintang-001',
        'parent_id' => 'root',
        'name' => 'penting.docx',
        'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'is_starred' => true,
    ]);
    $cache->upsert($accountId, [
        'file_id' => 'file-shared-0001',
        'parent_id' => 'root',
        'name' => 'dibagi.pdf',
        'mime_type' => 'application/pdf',
        'shared_with_me' => true,
        'owner_email' => 'other@example.test',
    ]);

    // Idempotensi upsert.
    $cache->upsert($accountId, [
        'file_id' => 'file-laporan-01',
        'parent_id' => 'root',
        'name' => 'laporan-final.pdf',
        'mime_type' => 'application/pdf',
        'size' => 2048,
        'modified_time' => '2026-01-12T09:00:00.000Z',
    ]);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM drive_files WHERE google_account_id = ?');
    $stmt->execute([$accountId]);
    $check((int) $stmt->fetchColumn() === 6, 'Upsert tidak membuat duplikat');

    $root = $cache->listForUser($userId, ['view' => 'root']);
    $check($root['total'] === 4, 'Drive Saya hanya menampilkan item root non-sampah');
    $check($root['items'][0]['is_folder'] === true, 'Folder tampil sebelum file');

    $folder = $cache->listForUser($userId, ['view' => 'folder', 'folder_id' => $folderId]);
    $check($folder['total'] === 1 && $folder['items'][0]['name'] === 'catatan.txt', 'Isi folder terfilter benar');

    $trash = $cache->listForUser($userId, ['view' => 'trash']);
    $check($trash['total'] === 1 && $trash['items'][0]['name'] === 'sampah.zip', 'Sampah hanya berisi file terhapus');

    $starred = $cache->listForUser($userId, ['view' => 'starred']);
    $check($starred['total'] === 1, 'Filter berbintang bekerja');

    $shared = $cache->listForUser($userId, ['view' => 'shared']);
    $check($shared['total'] === 1, 'Filter dibagikan bekerja');

    $search = $cache->listForUser($userId, ['view' => 'all', 'q' => 'laporan']);
    $check($search['total'] === 1 && $search['items'][0]['name'] === 'laporan-final.pdf', 'Pencarian nama dari cache');

    $counts = $cache->countsForUser($userId, ['account_ids' => [$accountId]]);
    $check($counts['trash'] === 1, 'Hitungan sampah akurat');
    $check($counts['starred'] === 1, 'Hitungan berbintang akurat');
    $check($counts['root'] === 4, 'Hitungan root akurat');
    $check($counts['all'] === 5, 'Hitungan semua file non-sampah akurat');

    $path = $cache->folderPath($userId, $accountId, $folderId);
    $check(count($path) === 1 && $path[0]['id'] === $folderId, 'Breadcrumb folder terbentuk');

    $totals = $cache->accountTotals($userId);
    $check(isset($totals[$accountId]) && $totals[$accountId]['total'] === 5, 'Ringkasan per akun menghitung file non-sampah');

    $check($cache->find($accountId, 'file-laporan-01') !== null, 'Cari metadata per file');
    $check($cache->accountIdForFile($userId, 'file-laporan-01') === $accountId, 'Cari akun pemilik file');
    $cache->delete($accountId, 'file-catatan-001');
    $check($cache->find($accountId, 'file-catatan-001') === null, 'Hapus metadata bekerja');
} finally {
    $pdo->rollBack();
}

echo "\n";

if ($failures === 0) {
    echo "Semua uji Fase 7 lulus.\n";
    exit(0);
}

echo "{$failures} uji gagal.\n";
exit(1);
