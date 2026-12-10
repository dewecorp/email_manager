<?php

declare(strict_types=1);

namespace App\Services\Gmail;

use App\Security\AuditLogger;
use App\Services\AccountService;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Gmail\Label as GmailLabel;
use Throwable;

final class LabelService
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly GmailServiceFactory $gmailFactory,
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function listForAccount(int $userId, int $accountId): array
    {
        $this->account($userId, $accountId);
        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        try {
            $response = $gmail->users_labels->listUsersLabels('me');
        } catch (GoogleServiceException $e) {
            throw new GmailException('Gagal mengambil label Gmail.', 502);
        }

        $labels = [];
        foreach ((array) $response->getLabels() as $label) {
            if (!$label instanceof GmailLabel) {
                continue;
            }

            $color = $label->getColor();
            $labels[] = [
                'id' => (string) $label->getId(),
                'name' => (string) $label->getName(),
                'type' => (string) $label->getType(),
                'messages_total' => (int) ($label->getMessagesTotal() ?? 0),
                'messages_unread' => (int) ($label->getMessagesUnread() ?? 0),
                'color' => $color !== null ? [
                    'text' => $color->getTextColor(),
                    'background' => $color->getBackgroundColor(),
                ] : null,
            ];
        }

        usort($labels, static function (array $a, array $b): int {
            $systemA = $a['type'] === 'system' ? 1 : 0;
            $systemB = $b['type'] === 'system' ? 1 : 0;

            return $systemA === $systemB
                ? strcasecmp($a['name'], $b['name'])
                : $systemA <=> $systemB;
        });

        return $labels;
    }

    /** @return array<string, mixed> */
    public function create(int $userId, int $accountId, string $name, ?string $backgroundColor = null): array
    {
        $name = $this->validateName($name);
        $this->account($userId, $accountId);
        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        $label = new GmailLabel();
        $label->setName($name);
        $label->setLabelListVisibility('labelShow');
        $label->setMessageListVisibility('show');

        if ($backgroundColor !== null && $backgroundColor !== '') {
            $label->setColor($this->color($backgroundColor));
        }

        try {
            $created = $gmail->users_labels->create('me', $label);
        } catch (GoogleServiceException $e) {
            throw new GmailException($this->labelError($e, 'Gagal membuat label.'), 422);
        }

        AuditLogger::log('label_created', ['name' => $name], $userId, $accountId, 'gmail_label', (string) $created->getId());

        return $this->mapLabel($created);
    }

    /** @return array<string, mixed> */
    public function update(int $userId, int $accountId, string $labelId, string $name, ?string $backgroundColor = null): array
    {
        $labelId = $this->validateId($labelId);
        $name = $this->validateName($name);
        $this->account($userId, $accountId);
        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        $label = new GmailLabel();
        $label->setName($name);
        if ($backgroundColor !== null && $backgroundColor !== '') {
            $label->setColor($this->color($backgroundColor));
        }

        try {
            $updated = $gmail->users_labels->patch('me', $labelId, $label);
        } catch (GoogleServiceException $e) {
            throw new GmailException($this->labelError($e, 'Gagal mengubah label.'), 422);
        }

        AuditLogger::log('label_updated', ['name' => $name], $userId, $accountId, 'gmail_label', $labelId);

        return $this->mapLabel($updated);
    }

    public function delete(int $userId, int $accountId, string $labelId): void
    {
        $labelId = $this->validateId($labelId);
        $this->account($userId, $accountId);
        $gmail = $this->gmailFactory->forAccount($userId, $accountId);

        try {
            $gmail->users_labels->delete('me', $labelId);
        } catch (GoogleServiceException $e) {
            throw new GmailException($this->labelError($e, 'Gagal menghapus label.'), 422);
        }

        AuditLogger::log('label_deleted', [], $userId, $accountId, 'gmail_label', $labelId);
    }

    /** @return array<string, mixed> */
    private function account(int $userId, int $accountId): array
    {
        $account = $this->accounts->findForUser($userId, $accountId);
        if ($account === null) {
            throw new GmailException('Akun tidak ditemukan.', 404);
        }

        return $account;
    }

    private function validateName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 225) {
            throw new GmailException('Nama label wajib 1–225 karakter.', 422);
        }

        return $name;
    }

    private function validateId(string $labelId): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $labelId)) {
            throw new GmailException('ID label tidak valid.', 422);
        }

        return $labelId;
    }

    private function color(string $hex): \Google\Service\Gmail\LabelColor
    {
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            throw new GmailException('Warna label tidak valid.', 422);
        }

        return new \Google\Service\Gmail\LabelColor([
            'textColor' => $hex,
            'backgroundColor' => $hex,
        ]);
    }

    /** @return array<string, mixed> */
    private function mapLabel(GmailLabel $label): array
    {
        $color = $label->getColor();

        return [
            'id' => (string) $label->getId(),
            'name' => (string) $label->getName(),
            'type' => (string) $label->getType(),
            'messages_total' => (int) ($label->getMessagesTotal() ?? 0),
            'messages_unread' => (int) ($label->getMessagesUnread() ?? 0),
            'color' => $color !== null ? [
                'text' => $color->getTextColor(),
                'background' => $color->getBackgroundColor(),
            ] : null,
        ];
    }

    private function labelError(GoogleServiceException $e, string $fallback): string
    {
        $message = $e->getMessage();

        if ($e->getCode() === 409 || stripos($message, 'exists') !== false || stripos($message, 'duplicate') !== false) {
            return 'Label dengan nama tersebut sudah ada.';
        }

        if ($e->getCode() === 400) {
            return 'Label sistem tidak dapat diubah atau nama label tidak valid.';
        }

        return $fallback;
    }
}
