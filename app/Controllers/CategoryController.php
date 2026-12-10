<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Security\SessionManager;
use App\Services\CategoryService;
use RuntimeException;

final class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories)
    {
    }

    public function index(Request $request): Response
    {
        $user = SessionManager::user();

        return $this->ok(['categories' => $this->categories->listForUser((int) $user['id'])]);
    }

    public function store(Request $request): Response
    {
        $user = SessionManager::user();

        try {
            $category = $this->categories->create(
                (int) $user['id'],
                (string) $request->input('name', ''),
                (string) $request->input('color', '#64748b'),
            );
        } catch (RuntimeException $e) {
            return $this->fail('validation_error', $e->getMessage(), 422);
        }

        return $this->ok(['category' => $category], 201);
    }

    public function update(Request $request, string $id): Response
    {
        $user = SessionManager::user();

        try {
            $category = $this->categories->update(
                (int) $user['id'],
                (int) $id,
                (string) $request->input('name', ''),
                (string) $request->input('color', '#64748b'),
            );
        } catch (RuntimeException $e) {
            $status = $e->getCode() >= 400 ? (int) $e->getCode() : 422;
            return $this->fail('validation_error', $e->getMessage(), $status);
        }

        return $this->ok(['category' => $category]);
    }

    public function destroy(Request $request, string $id): Response
    {
        $user = SessionManager::user();

        try {
            $this->categories->delete((int) $user['id'], (int) $id);
        } catch (RuntimeException $e) {
            $status = $e->getCode() >= 400 ? (int) $e->getCode() : 422;
            return $this->fail('delete_failed', $e->getMessage(), $status);
        }

        return $this->ok(['message' => 'Kategori dihapus.']);
    }
}
