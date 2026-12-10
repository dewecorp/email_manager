<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Gmail\GmailException;
use App\Services\Gmail\LabelService;

final class LabelController extends Controller
{
    public function __construct(private readonly LabelService $labels)
    {
    }

    public function index(Request $request, string $accountId): Response
    {
        try {
            $labels = $this->labels->listForAccount((int) auth_user()['id'], (int) $accountId);
        } catch (GmailException $e) {
            return $this->fail('labels_failed', $e->getMessage(), $e->httpStatus);
        }

        return $this->ok(['labels' => $labels]);
    }

    public function store(Request $request, string $accountId): Response
    {
        try {
            $label = $this->labels->create(
                (int) auth_user()['id'],
                (int) $accountId,
                (string) $request->input('name', ''),
                $request->input('color') !== null ? (string) $request->input('color') : null,
            );
        } catch (GmailException $e) {
            return $this->fail('label_create_failed', $e->getMessage(), $e->httpStatus);
        }

        return $this->ok(['label' => $label], 201);
    }

    public function update(Request $request, string $accountId, string $labelId): Response
    {
        try {
            $label = $this->labels->update(
                (int) auth_user()['id'],
                (int) $accountId,
                $labelId,
                (string) $request->input('name', ''),
                $request->input('color') !== null ? (string) $request->input('color') : null,
            );
        } catch (GmailException $e) {
            return $this->fail('label_update_failed', $e->getMessage(), $e->httpStatus);
        }

        return $this->ok(['label' => $label]);
    }

    public function destroy(Request $request, string $accountId, string $labelId): Response
    {
        try {
            $this->labels->delete((int) auth_user()['id'], (int) $accountId, $labelId);
        } catch (GmailException $e) {
            return $this->fail('label_delete_failed', $e->getMessage(), $e->httpStatus);
        }

        return $this->ok(['message' => 'Label dihapus.']);
    }
}
