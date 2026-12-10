<?php

declare(strict_types=1);

namespace App\Services\Gmail;

use InvalidArgumentException;

/**
 * Builds RFC 2822 MIME messages for the Gmail API (raw, base64url).
 */
final class MimeBuilder
{
    /**
     * @param array{
     *   from_email: string, from_name?: ?string, to?: array<int,string>, cc?: array<int,string>,
     *   bcc?: array<int,string>, subject?: string, html?: string, text?: ?string,
     *   in_reply_to?: ?string, references?: ?string,
     *   attachments?: array<int, array{name: string, mime: string, data: string}>
     * } $options
     */
    public static function build(array $options): string
    {
        $fromEmail = self::sanitizeHeader((string) ($options['from_email'] ?? ''));
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Alamat pengirim tidak valid.');
        }

        $fromName = self::sanitizeHeader((string) ($options['from_name'] ?? ''));
        $subject = self::sanitizeHeader((string) ($options['subject'] ?? ''));
        $html = (string) ($options['html'] ?? '');
        $text = $options['text'] ?? null;
        $text = $text !== null ? (string) $text : self::htmlToText($html);

        $attachments = $options['attachments'] ?? [];
        $hasAttachments = $attachments !== [];

        $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
        $messageId = '<' . bin2hex(random_bytes(16)) . '@' . $domain . '>';

        $headers = [];
        $headers[] = 'From: ' . self::formatAddress($fromEmail, $fromName);
        foreach (['to' => 'To', 'cc' => 'Cc', 'bcc' => 'Bcc'] as $key => $label) {
            $list = array_values(array_filter(array_map('trim', (array) ($options[$key] ?? []))));
            if ($list !== []) {
                $headers[] = $label . ': ' . implode(', ', array_map([self::class, 'validateEmail'], $list));
            }
        }

        $headers[] = 'Subject: ' . self::encodeHeader($subject);
        $headers[] = 'Date: ' . date('r');
        $headers[] = 'Message-ID: ' . $messageId;
        $headers[] = 'MIME-Version: 1.0';

        if (!empty($options['in_reply_to'])) {
            $headers[] = 'In-Reply-To: ' . self::sanitizeHeader((string) $options['in_reply_to']);
        }
        if (!empty($options['references'])) {
            $headers[] = 'References: ' . self::sanitizeHeader((string) $options['references']);
        }

        $altBoundary = 'alt_' . bin2hex(random_bytes(12));
        $alternative = "--{$altBoundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text), 76, "\r\n")
            . "--{$altBoundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html), 76, "\r\n")
            . "--{$altBoundary}--";

        if ($hasAttachments) {
            $mixedBoundary = 'mix_' . bin2hex(random_bytes(12));
            $headers[] = 'Content-Type: multipart/mixed; boundary="' . $mixedBoundary . '"';

            $body = "--{$mixedBoundary}\r\n"
                . "Content-Type: multipart/alternative; boundary=\"{$altBoundary}\"\r\n\r\n"
                . $alternative . "\r\n";

            foreach ($attachments as $attachment) {
                $name = self::sanitizeFilename((string) ($attachment['name'] ?? 'lampiran'));
                $mime = self::sanitizeHeader((string) ($attachment['mime'] ?? 'application/octet-stream'));
                $data = (string) ($attachment['data'] ?? '');

                $body .= "--{$mixedBoundary}\r\n"
                    . 'Content-Type: ' . $mime . '; name="' . $name . '"; name*=UTF-8\'\'' . rawurlencode($name) . "\r\n"
                    . "Content-Transfer-Encoding: base64\r\n"
                    . 'Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name) . "\r\n\r\n"
                    . chunk_split(base64_encode($data), 76, "\r\n");
            }

            $body .= "--{$mixedBoundary}--";
        } else {
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"';
            $body = $alternative;
        }

        $mime = implode("\r\n", $headers) . "\r\n\r\n" . $body;

        return rtrim(strtr(base64_encode($mime), '+/', '-_'), '=');
    }

    public static function formatAddress(string $email, ?string $name = null): string
    {
        $email = self::validateEmail($email);
        $name = self::sanitizeHeader($name ?? '');

        if ($name === '') {
            return $email;
        }

        if (preg_match('/[^\x20-\x7E]/', $name)) {
            return self::encodeHeader($name) . ' <' . $email . '>';
        }

        return '"' . str_replace('"', '\\"', $name) . '" <' . $email . '>';
    }

    public static function encodeHeader(string $value): string
    {
        $value = self::sanitizeHeader($value);

        if ($value === '' || !preg_match('/[^\x20-\x7E]/', $value)) {
            return $value;
        }

        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    public static function validateEmail(string $email): string
    {
        $email = self::sanitizeHeader($email);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Alamat email tidak valid: ' . $email);
        }

        return $email;
    }

    public static function sanitizeHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }

    public static function sanitizeFilename(string $name): string
    {
        $name = basename(str_replace(["\r", "\n", "\0"], '', $name));
        $name = preg_replace('/[^\pL\pN._ -]+/u', '_', $name) ?? 'lampiran';
        $name = trim($name);

        return $name === '' ? 'lampiran' : mb_substr($name, 0, 180);
    }

    public static function htmlToText(string $html): string
    {
        $text = preg_replace('#<(br|/p|/div|/li|/tr)[^>]*>#i', "\n", $html) ?? $html;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
