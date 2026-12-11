<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\AuditLogger;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Tarik rilis terbaru dari server pembaruan lalu terapkan ke instalasi lokal.
 * Mempertahankan file runtime (konfigurasi, upload, storage, dependency).
 */
final class UpdateService
{
    private string $repository;
    private string $branch;
    private string $archiveUrl;
    private int $timeout;
    private bool $runMigrations;
    /** @var array<int, string> */
    private array $protected;

    /** @var resource|null */
    private $lockHandle = null;

    public function __construct()
    {
        $config = (array) config('update', []);

        $this->repository = (string) ($config['repository'] ?? '');
        $this->branch = (string) ($config['branch'] ?? 'master');
        $this->archiveUrl = (string) ($config['archive_url'] ?? '');
        $this->timeout = max(30, (int) ($config['timeout'] ?? 180));
        $this->runMigrations = (bool) ($config['run_migrations'] ?? false);
        $this->protected = array_values(array_map(
            static fn (string $path): string => trim(str_replace('\\', '/', $path), '/'),
            (array) ($config['protected'] ?? []),
        ));
    }

    /**
     * @return array{changed:int, migrated:int, backup:string, version:string, message:string}
     */
    public function run(?int $userId = null): array
    {
        @set_time_limit(0);

        $previousVersion = (string) config('app.version', '');
        $workDir = $this->createWorkDir();
        $zipPath = $workDir . '/source.zip';
        $backupPath = '';
        $copied = [];

        $this->acquireLock();

        try {
            $this->guardWorkingTree();

            $this->download($this->resolveArchiveUrl(), $zipPath);

            $extractDir = $workDir . '/source';
            $this->extract($zipPath, $extractDir);
            $root = $this->resolveRoot($extractDir);

            $changed = $this->collectChangedFiles($root);
            $version = $this->readVersion($root);

            if ($changed === []) {
                return [
                    'changed' => 0,
                    'migrated' => 0,
                    'backup' => '',
                    'version' => $version,
                    'message' => 'Aplikasi sudah menggunakan versi terbaru' . ($version !== '' ? ' (v' . $version . ')' : '') . '.',
                ];
            }

            $backupPath = $this->backup($changed);

            try {
                foreach ($changed as $relative) {
                    if ($this->isProtected($relative)) {
                        continue;
                    }

                    $source = $root . '/' . $relative;
                    $target = base_path($relative);

                    $dir = dirname($target);
                    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                        throw new RuntimeException('Gagal membuat folder ' . $dir . '.');
                    }

                    if (!@copy($source, $target)) {
                        throw new RuntimeException('Gagal menulis file ' . $relative . '.');
                    }

                    $copied[] = $relative;
                }
            } catch (Throwable $e) {
                $this->rollback($backupPath);
                throw new RuntimeException('Pembaruan dibatalkan dan file lama dipulihkan: ' . $e->getMessage(), 0, $e);
            }

            clearstatcache(true);
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            // Database tidak pernah ditimpa. Migrasi hanya jalan bila diaktifkan eksplisit.
            $migrated = $this->runMigrations ? $this->migrate() : 0;

            // Pastikan nomor versi ikut berubah setiap pembaruan berhasil.
            $version = $this->ensureVersionChanged($version, $previousVersion);

            $message = sprintf('Berhasil menerapkan %d file pembaruan.', count($copied));
            if ($version !== '') {
                $message .= ' Versi aplikasi sekarang v' . $version . '.';
            }
            if ($migrated > 0) {
                $message .= sprintf(' %d migrasi database diterapkan.', $migrated);
            } elseif (!$this->runMigrations && $this->hasPendingMigrations()) {
                $message .= ' Ada migrasi database baru; jalankan "php bin/migrate.php" secara manual bila diperlukan.';
            }

            if (in_array('composer.json', $copied, true) || in_array('composer.lock', $copied, true)) {
                $message .= ' Jalankan "composer install" di server untuk memperbarui dependency.';
            }

            $this->writeState([
                'updated_at' => date('Y-m-d H:i:s'),
                'version' => $version,
                'changed' => count($copied),
                'migrations' => $migrated,
            ]);

            if ($userId !== null) {
                AuditLogger::log('application_updated', [
                    'version' => $version,
                    'changed' => count($copied),
                    'migrations' => $migrated,
                ], $userId);
            }

            return [
                'changed' => count($copied),
                'migrated' => $migrated,
                'backup' => $backupPath,
                'version' => $version,
                'message' => $message,
            ];
        } catch (Throwable $e) {
            Logger::error('update_failed', ['message' => $e->getMessage()]);
            throw $e;
        } finally {
            $this->releaseLock();
            $this->removeDirectory($workDir);
        }
    }

    private function resolveArchiveUrl(): string
    {
        if ($this->archiveUrl !== '') {
            return $this->archiveUrl;
        }

        if (preg_match('#github\.com[/:]([^/]+)/([^/]+?)(?:\.git)?$#i', $this->repository, $matches) !== 1) {
            throw new RuntimeException('Sumber pembaruan belum dikonfigurasi dengan benar.');
        }

        return sprintf(
            'https://codeload.github.com/%s/%s/zip/refs/heads/%s',
            $matches[1],
            $matches[2],
            rawurlencode($this->branch),
        );
    }

    /**
     * Tolak pembaruan bila repo lokal punya perubahan yang belum di-commit,
     * supaya pekerjaan lokal tidak tertimpa.
     */
    private function guardWorkingTree(): void
    {
        if (!is_dir(base_path('.git'))) {
            return;
        }

        if ($this->command('git --version') === null) {
            return;
        }

        $status = $this->command('git status --porcelain --untracked-files=no');
        if ($status === null) {
            return;
        }

        if (trim($status) !== '') {
            throw new RuntimeException(
                'Masih ada perubahan lokal yang belum disimpan. Commit atau simpan perubahan tersebut sebelum memperbarui aplikasi.',
            );
        }
    }

    private function download(string $url, string $destination): void
    {
        $handle = @fopen($destination, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Gagal menyiapkan file unduhan pembaruan.');
        }

        try {
            if (!function_exists('curl_init')) {
                $this->downloadWithStream($url, $handle);
                return;
            }

            $curl = curl_init($url);
            if ($curl === false) {
                throw new RuntimeException('Gagal memulai unduhan pembaruan.');
            }

            curl_setopt_array($curl, [
                CURLOPT_FILE => $handle,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 20,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_FAILONERROR => false,
                CURLOPT_USERAGENT => 'EmailManager-Updater/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $ok = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $error = curl_error($curl);
            curl_close($curl);

            if ($ok === false || $status !== 200) {
                throw new RuntimeException(
                    'Gagal mengunduh paket pembaruan'
                    . ($status > 0 ? ' (HTTP ' . $status . ')' : '')
                    . ($error !== '' ? ': ' . $error : '.'),
                );
            }
        } finally {
            fclose($handle);
        }

        if (!is_file($destination) || filesize($destination) === 0) {
            throw new RuntimeException('Paket pembaruan kosong atau tidak valid.');
        }
    }

    /** @param resource $handle */
    private function downloadWithStream(string $url, $handle): void
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => $this->timeout,
                'follow_location' => 1,
                'max_redirects' => 5,
                'user_agent' => 'EmailManager-Updater/1.0',
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $source = @fopen($url, 'rb', false, $context);
        if ($source === false) {
            throw new RuntimeException('Gagal mengunduh paket pembaruan.');
        }

        stream_copy_to_stream($source, $handle);
        fclose($source);
    }

    private function extract(string $zipPath, string $destination): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Paket pembaruan tidak dapat dibuka.');
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (str_contains($name, '../') || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name) === 1) {
                    throw new RuntimeException('Paket pembaruan berisi path yang tidak aman.');
                }
            }

            if (!is_dir($destination) && !@mkdir($destination, 0775, true) && !is_dir($destination)) {
                throw new RuntimeException('Gagal menyiapkan folder ekstraksi pembaruan.');
            }

            if (!$zip->extractTo($destination)) {
                throw new RuntimeException('Gagal mengekstrak paket pembaruan.');
            }
        } finally {
            $zip->close();
        }
    }

    private function resolveRoot(string $extractDir): string
    {
        $entries = array_values(array_filter(
            scandir($extractDir) ?: [],
            static fn (string $entry): bool => $entry !== '.' && $entry !== '..',
        ));

        if (count($entries) === 1 && is_dir($extractDir . '/' . $entries[0])) {
            return $extractDir . '/' . $entries[0];
        }

        return $extractDir;
    }

    /** @return array<int, string> */
    private function collectChangedFiles(string $root): array
    {
        $changed = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

            if ($this->isProtected($relative)) {
                continue;
            }

            $target = base_path($relative);

            if (!is_file($target) || sha1_file($target) !== sha1_file($file->getPathname())) {
                $changed[] = $relative;
            }
        }

        sort($changed);

        return $changed;
    }

    private function isProtected(string $relative): bool
    {
        foreach ($this->protected as $path) {
            if ($path === '') {
                continue;
            }

            if ($relative === $path || str_starts_with($relative, $path . '/')) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, string> $files */
    private function backup(array $files): string
    {
        $dir = storage_path('backups');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder backup tidak dapat dibuat. Pembaruan dibatalkan.');
        }

        $path = $dir . '/update-' . date('Ymd-His') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat backup sebelum pembaruan. Pembaruan dibatalkan.');
        }

        try {
            foreach ($files as $relative) {
                $absolute = base_path($relative);
                if (is_file($absolute)) {
                    $zip->addFile($absolute, $relative);
                }
            }
        } finally {
            $zip->close();
        }

        if (!is_file($path)) {
            throw new RuntimeException('Backup sebelum pembaruan gagal dibuat. Pembaruan dibatalkan.');
        }

        return $path;
    }

    private function rollback(string $backupPath): void
    {
        if ($backupPath === '' || !is_file($backupPath)) {
            return;
        }

        $zip = new ZipArchive();
        if ($zip->open($backupPath) !== true) {
            return;
        }

        try {
            if (!$zip->extractTo(base_path())) {
                Logger::error('update_rollback_failed', ['backup' => $backupPath]);
            }
        } finally {
            $zip->close();
        }

        clearstatcache(true);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function readVersion(string $root): string
    {
        $file = $root . '/config/app.php';
        if (!is_file($file)) {
            return '';
        }

        $contents = (string) file_get_contents($file);
        if (preg_match("/'version'\s*=>\s*'([^']*)'/", $contents, $matches) === 1) {
            return trim($matches[1]);
        }

        return '';
    }

    /**
     * Pastikan versi naik setiap pembaruan berhasil: pakai versi paket bila lebih baru,
     * jika tidak naikkan patch dari versi terpasang.
     */
    private function ensureVersionChanged(string $version, string $previous): string
    {
        if ($version !== '' && ($previous === '' || version_compare($version, $previous, '>'))) {
            return $version;
        }

        $base = $previous !== '' ? $previous : $version;

        if (preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $base, $matches) === 1) {
            $next = $matches[1] . '.' . $matches[2] . '.' . ((int) $matches[3] + 1);
        } else {
            $next = $base !== '' ? $base . '-update' : '0.1.1';
        }

        $this->writeVersion($next);

        return $next;
    }

    private function writeVersion(string $version): void
    {
        $file = base_path('config/app.php');
        if (!is_file($file)) {
            return;
        }

        $contents = (string) file_get_contents($file);

        if (preg_match("/'version'\s*=>\s*'[^']*'/", $contents) === 1) {
            $contents = (string) preg_replace(
                "/'version'\s*=>\s*'[^']*'/",
                "'version' => '" . addcslashes($version, "'\\") . "'",
                $contents,
                1,
            );
        } else {
            $contents = (string) preg_replace(
                "/('name'\s*=>\s*[^,\n]+,)/",
                "$1\n    'version' => '" . addcslashes($version, "'\\") . "',",
                $contents,
                1,
            );
        }

        @file_put_contents($file, $contents, LOCK_EX);
    }

    private function hasPendingMigrations(): bool
    {
        try {
            $pdo = Database::connection();
            $exists = $pdo->query("SHOW TABLES LIKE 'schema_migrations'")->fetchColumn();
            if ($exists === false) {
                return false;
            }

            $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
            $files = glob(base_path('database/migrations') . '/*.sql') ?: [];

            foreach ($files as $file) {
                if (!in_array(basename($file), $applied, true)) {
                    return true;
                }
            }
        } catch (Throwable $e) {
            return false;
        }

        return false;
    }

    private function migrate(): int
    {
        $pdo = Database::connection();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(50) NOT NULL PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB'
        );

        $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob(base_path('database/migrations') . '/*.sql') ?: [];
        sort($files);

        $ran = 0;
        foreach ($files as $file) {
            $version = basename($file);
            if (in_array($version, $applied, true)) {
                continue;
            }

            $sql = (string) file_get_contents($file);
            $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];

            foreach ($statements as $statement) {
                $statement = trim((string) preg_replace('/^\s*--.*$/m', '', $statement));
                if ($statement === '') {
                    continue;
                }
                $pdo->exec($statement);
            }

            $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)')->execute([$version]);
            $ran++;
        }

        Database::reset();

        return $ran;
    }

    /** @param array<string, mixed> $state */
    private function writeState(array $state): void
    {
        $dir = storage_path('cache');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        @file_put_contents(
            $dir . '/update-state.json',
            (string) json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            LOCK_EX,
        );
    }

    private function createWorkDir(): string
    {
        $base = storage_path('cache');
        if (!is_dir($base)) {
            @mkdir($base, 0775, true);
        }

        if (!is_dir($base) || !is_writable($base)) {
            $base = rtrim(sys_get_temp_dir(), '/\\');
        }

        $dir = $base . '/update-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder sementara pembaruan tidak dapat dibuat.');
        }

        return $dir;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($dir);
    }

    private function acquireLock(): void
    {
        $dir = storage_path('locks');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $path = $dir . '/update.lock';
        $handle = @fopen($path, 'c');

        if ($handle === false) {
            throw new RuntimeException('File kunci pembaruan tidak dapat dibuat.');
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new RuntimeException('Proses pembaruan lain sedang berjalan. Coba lagi beberapa saat.', 423);
        }

        $this->lockHandle = $handle;
    }

    private function releaseLock(): void
    {
        if (is_resource($this->lockHandle)) {
            flock($this->lockHandle, LOCK_UN);
            fclose($this->lockHandle);
        }

        $this->lockHandle = null;
    }

    /**
     * Jalankan perintah shell singkat, kembalikan stdout, atau null bila tidak tersedia.
     */
    private function command(string $command): ?string
    {
        if (!function_exists('proc_open')) {
            return null;
        }

        $descriptor = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptor, $pipes, base_path());
        if (!is_resource($process)) {
            return null;
        }

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        return $code === 0 ? $output : null;
    }
}
