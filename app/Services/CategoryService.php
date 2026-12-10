<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Security\AuditLogger;
use PDO;
use RuntimeException;

final class CategoryService
{
    /** @return array<int, array<string, mixed>> */
    public function listForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, (SELECT COUNT(*) FROM google_accounts ga WHERE ga.category_id = c.id) AS account_count
             FROM account_categories c
             WHERE c.user_id = ?
             ORDER BY c.sort_order ASC, c.id ASC'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(int $userId, string $name, string $color): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 60) {
            throw new RuntimeException('Nama kategori wajib 1–60 karakter.', 422);
        }

        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            throw new RuntimeException('Warna tidak valid.', 422);
        }

        $pdo = Database::connection();
        $slug = $this->uniqueSlug($pdo, $userId, $name);

        $sort = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM account_categories WHERE user_id = ?');
        $sort->execute([$userId]);

        $pdo->prepare(
            'INSERT INTO account_categories (user_id, name, slug, color, is_system, sort_order)
             VALUES (?, ?, ?, ?, 0, ?)'
        )->execute([$userId, $name, $slug, strtolower($color), (int) $sort->fetchColumn()]);

        $id = (int) $pdo->lastInsertId();
        AuditLogger::log('category_created', ['name' => $name], $userId, null, 'account_category', (string) $id);

        return $this->find($userId, $id) ?? [];
    }

    public function update(int $userId, int $categoryId, string $name, string $color): array
    {
        $category = $this->find($userId, $categoryId);
        if ($category === null) {
            throw new RuntimeException('Kategori tidak ditemukan.', 404);
        }

        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 60) {
            throw new RuntimeException('Nama kategori wajib 1–60 karakter.', 422);
        }

        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            throw new RuntimeException('Warna tidak valid.', 422);
        }

        Database::connection()->prepare(
            'UPDATE account_categories SET name = ?, color = ? WHERE id = ? AND user_id = ?'
        )->execute([$name, strtolower($color), $categoryId, $userId]);

        AuditLogger::log('category_updated', ['name' => $name], $userId, null, 'account_category', (string) $categoryId);

        return $this->find($userId, $categoryId) ?? [];
    }

    public function delete(int $userId, int $categoryId): void
    {
        $category = $this->find($userId, $categoryId);
        if ($category === null) {
            throw new RuntimeException('Kategori tidak ditemukan.', 404);
        }

        if ((int) $category['is_system'] === 1) {
            throw new RuntimeException('Kategori sistem tidak dapat dihapus.', 422);
        }

        Database::connection()
            ->prepare('DELETE FROM account_categories WHERE id = ? AND user_id = ?')
            ->execute([$categoryId, $userId]);

        AuditLogger::log('category_deleted', ['name' => $category['name']], $userId, null, 'account_category', (string) $categoryId);
    }

    public function find(int $userId, int $categoryId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM account_categories WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([$categoryId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function uniqueSlug(PDO $pdo, int $userId, string $name): string
    {
        $base = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $this->ascii($name)) ?? '', '-'));
        $base = $base === '' ? 'kategori' : mb_substr($base, 0, 50);
        $slug = $base;
        $suffix = 2;

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM account_categories WHERE user_id = ? AND slug = ?');
        while (true) {
            $stmt->execute([$userId, $slug]);
            if ((int) $stmt->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $base . '-' . $suffix++;
        }
    }

    private function ascii(string $value): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return $converted === false ? $value : $converted;
    }
}
