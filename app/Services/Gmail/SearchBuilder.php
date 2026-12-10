<?php

declare(strict_types=1);

namespace App\Services\Gmail;

final class SearchBuilder
{
    /**
     * @param array{
     *   q?: ?string,
     *   from?: ?string,
     *   to?: ?string,
     *   subject?: ?string,
     *   has_attachment?: ?bool,
     *   label?: ?string,
     *   after?: ?string,
     *   before?: ?string,
     *   is_starred?: ?bool,
     *   is_unread?: ?bool
     * } $filters
     */
    public static function build(array $filters): string
    {
        $parts = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $parts[] = $q;
        }

        $from = trim((string) ($filters['from'] ?? ''));
        if ($from !== '') {
            $parts[] = 'from:' . self::escape($from);
        }

        $to = trim((string) ($filters['to'] ?? ''));
        if ($to !== '') {
            $parts[] = 'to:' . self::escape($to);
        }

        $subject = trim((string) ($filters['subject'] ?? ''));
        if ($subject !== '') {
            $parts[] = 'subject:' . self::escape($subject);
        }

        if (!empty($filters['has_attachment'])) {
            $parts[] = 'has:attachment';
        }

        $label = trim((string) ($filters['label'] ?? ''));
        if ($label !== '') {
            $parts[] = 'label:' . self::escape($label);
        }

        $after = trim((string) ($filters['after'] ?? ''));
        if ($after !== '' && strtotime($after) !== false) {
            $parts[] = 'after:' . date('Y/m/d', strtotime($after));
        }

        $before = trim((string) ($filters['before'] ?? ''));
        if ($before !== '' && strtotime($before) !== false) {
            $parts[] = 'before:' . date('Y/m/d', strtotime($before));
        }

        if (!empty($filters['is_starred'])) {
            $parts[] = 'is:starred';
        }

        if (!empty($filters['is_unread'])) {
            $parts[] = 'is:unread';
        }

        return trim(implode(' ', $parts));
    }

    private static function escape(string $value): string
    {
        if (str_contains($value, ' ')) {
            return '"' . str_replace('"', '\\"', $value) . '"';
        }

        return $value;
    }
}
