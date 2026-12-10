<?php

declare(strict_types=1);

namespace App\Services\Gmail;

use Google\Service\Gmail\Message;
use Google\Service\Gmail\MessagePart;
use Google\Service\Gmail\MessagePartHeader;

/**
 * Converts Gmail API messages into the row shape used by the local cache and UI.
 */
final class GmailMessageMapper
{
    /** @return array<string, mixed> */
    public static function metadata(Message $message): array
    {
        $payload = $message->getPayload();
        $headers = self::headers($payload?->getHeaders() ?? []);
        $labelIds = array_values(array_filter((array) ($message->getLabelIds() ?? []), 'is_string'));
        $from = self::parseAddress((string) ($headers['from'] ?? ''));
        $internalMs = (int) ($message->getInternalDate() ?? 0);

        return [
            'gmail_message_id' => (string) $message->getId(),
            'thread_id' => (string) $message->getThreadId(),
            'history_id' => $message->getHistoryId() !== null ? (int) $message->getHistoryId() : null,
            'from_name' => $from['name'] !== '' ? mb_substr($from['name'], 0, 255) : null,
            'from_email' => $from['email'] !== '' ? mb_substr($from['email'], 0, 254) : null,
            'to_emails' => self::parseAddressList((string) ($headers['to'] ?? '')),
            'cc_emails' => self::parseAddressList((string) ($headers['cc'] ?? '')),
            'subject' => mb_substr((string) ($headers['subject'] ?? '(tanpa subjek)'), 0, 998),
            'snippet' => mb_substr((string) ($message->getSnippet() ?? ''), 0, 255),
            'internal_date' => date('Y-m-d H:i:s', $internalMs > 0 ? intdiv($internalMs, 1000) : time()),
            'is_unread' => in_array('UNREAD', $labelIds, true) ? 1 : 0,
            'is_starred' => in_array('STARRED', $labelIds, true) ? 1 : 0,
            'is_important' => in_array('IMPORTANT', $labelIds, true) ? 1 : 0,
            'has_attachment' => self::hasAttachment($payload) ? 1 : 0,
            'label_ids' => $labelIds,
            'folder' => self::folderFromLabels($labelIds),
            'category' => self::categoryFromLabels($labelIds),
            'size_estimate' => (int) ($message->getSizeEstimate() ?? 0),
        ];
    }

    /**
     * Full message used by the reading pane. Bodies are not cached.
     *
     * @return array<string, mixed>
     */
    public static function detail(Message $message, bool $blockRemoteImages = true, int $accountId = 0, string $messageId = ''): array
    {
        $payload = $message->getPayload();
        $headers = self::headers($payload?->getHeaders() ?? []);
        $meta = self::metadata($message);

        $text = '';
        $html = '';
        $attachments = [];
        $inlineMap = [];

        if ($payload !== null) {
            self::walkParts($payload, $text, $html, $attachments, $inlineMap);
        }

        $html = self::replaceInlineImages($html, $inlineMap, $accountId, $messageId);

        if (trim($html) === '') {
            $html = $text !== ''
                ? nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
                : '';
        }

        if (trim($text) === '') {
            $text = MimeBuilder::htmlToText($html);
        }

        $cleanHtml = \App\Security\HtmlSanitizer::clean($html, $blockRemoteImages);

        $internalDate = (string) ($meta['internal_date'] ?? '');

        return array_merge($meta, [
            'account_id' => $accountId,
            'gmail_message_id' => $messageId !== '' ? $messageId : (string) $message->getId(),
            'date' => $internalDate !== '' ? date('c', strtotime($internalDate) ?: time()) : date('c'),
            'timestamp' => $internalDate !== '' ? (strtotime($internalDate) ?: time()) : time(),
            'from' => self::parseAddress((string) ($headers['from'] ?? '')),
            'to' => self::parseAddressList((string) ($headers['to'] ?? '')),
            'cc' => self::parseAddressList((string) ($headers['cc'] ?? '')),
            'bcc' => self::parseAddressList((string) ($headers['bcc'] ?? '')),
            'subject' => (string) ($headers['subject'] ?? '(tanpa subjek)'),
            'date_header' => (string) ($headers['date'] ?? ''),
            'message_id_header' => (string) ($headers['message-id'] ?? ''),
            'in_reply_to' => (string) ($headers['in-reply-to'] ?? ''),
            'references' => (string) ($headers['references'] ?? ''),
            'html' => $cleanHtml,
            'text' => $text,
            'raw_html_empty' => trim($html) === '',
            'attachments' => $attachments,
            'blocked_images' => $blockRemoteImages && preg_match('/data-blocked-image=/i', $cleanHtml) === 1,
        ]);
    }

    /** @param array<int, string> $labelIds */
    public static function folderFromLabels(array $labelIds): string
    {
        if (in_array('TRASH', $labelIds, true)) {
            return 'trash';
        }
        if (in_array('SPAM', $labelIds, true)) {
            return 'spam';
        }
        if (in_array('DRAFT', $labelIds, true)) {
            return 'draft';
        }
        if (in_array('SENT', $labelIds, true)) {
            return 'sent';
        }
        if (in_array('INBOX', $labelIds, true)) {
            return 'inbox';
        }

        return 'archive';
    }

    /**
     * Gmail tabs: Primary, Social, Promotions, Updates, Forums.
     *
     * @param array<int, string> $labelIds
     */
    public static function categoryFromLabels(array $labelIds): string
    {
        if (in_array('CATEGORY_SOCIAL', $labelIds, true)) {
            return 'social';
        }
        if (in_array('CATEGORY_PROMOTIONS', $labelIds, true)) {
            return 'promotions';
        }
        if (in_array('CATEGORY_UPDATES', $labelIds, true)) {
            return 'updates';
        }
        if (in_array('CATEGORY_FORUMS', $labelIds, true)) {
            return 'forums';
        }

        return 'primary';
    }

    /**
     * @param array<int, MessagePartHeader> $headers
     * @return array<string, string>
     */
    private static function headers(array $headers): array
    {
        $mapped = [];

        foreach ($headers as $header) {
            $name = strtolower((string) $header->getName());
            if ($name === '') {
                continue;
            }
            $value = (string) $header->getValue();
            $mapped[$name] = isset($mapped[$name]) ? $mapped[$name] . ', ' . $value : $value;
        }

        return $mapped;
    }

    private static function hasAttachment(?MessagePart $part): bool
    {
        if ($part === null) {
            return false;
        }

        $filename = (string) $part->getFilename();
        $body = $part->getBody();

        if ($filename !== '' && $body !== null && (string) $body->getAttachmentId() !== '') {
            return true;
        }

        foreach ((array) ($part->getParts() ?? []) as $child) {
            if ($child instanceof MessagePart && self::hasAttachment($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $attachments
     * @param array<string, string> $inlineMap
     */
    private static function walkParts(
        MessagePart $part,
        string &$text,
        string &$html,
        array &$attachments,
        array &$inlineMap,
    ): void {
        $mime = strtolower((string) $part->getMimeType());
        $filename = (string) $part->getFilename();
        $body = $part->getBody();
        $attachmentId = $body !== null ? (string) $body->getAttachmentId() : '';
        $data = $body !== null ? (string) $body->getData() : '';

        $contentId = '';
        foreach ((array) ($part->getHeaders() ?? []) as $header) {
            if (strtolower((string) $header->getName()) === 'content-id') {
                $contentId = trim((string) $header->getValue(), " \t<>");
                break;
            }
        }

        if ($filename !== '' || ($attachmentId !== '' && !in_array($mime, ['text/plain', 'text/html'], true))) {
            $attachment = [
                'id' => $attachmentId,
                'filename' => $filename !== '' ? $filename : 'lampiran',
                'mime_type' => $mime !== '' ? $mime : 'application/octet-stream',
                'size' => (int) ($body?->getSize() ?? 0),
                'content_id' => $contentId,
                'is_inline' => $isInline = ($contentId !== '' && str_starts_with($mime, 'image/')),
            ];

            if ($attachmentId !== '') {
                $attachments[] = $attachment;
                if ($isInline) {
                    $inlineMap[$contentId] = $attachmentId;
                }
            }
        } elseif ($mime === 'text/plain' && $data !== '') {
            $text .= self::decodeBody($data);
        } elseif ($mime === 'text/html' && $data !== '') {
            $html .= self::decodeBody($data);
        }

        foreach ((array) ($part->getParts() ?? []) as $child) {
            if ($child instanceof MessagePart) {
                self::walkParts($child, $text, $html, $attachments, $inlineMap);
            }
        }
    }

    private static function decodeBody(string $data): string
    {
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }

    /** @param array<string, string> $inlineMap */
    private static function replaceInlineImages(
        string $html,
        array $inlineMap,
        int $accountId,
        string $messageId,
    ): string {
        if ($html === '' || $inlineMap === []) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/cid:([^"\'\s>)]+)/i',
            static function (array $match) use ($inlineMap, $accountId, $messageId): string {
                $cid = rawurldecode(trim($match[1], '<>'));
                $attachmentId = $inlineMap[$cid] ?? null;

                if ($attachmentId === null) {
                    foreach ($inlineMap as $key => $value) {
                        if (strcasecmp($key, $cid) === 0) {
                            $attachmentId = $value;
                            break;
                        }
                    }
                }

                return $attachmentId !== null
                    ? '/api/v1/attachments/' . $accountId . '/' . rawurlencode($messageId) . '/' . rawurlencode($attachmentId)
                    : 'cid:' . $match[1];
            },
            $html,
        );
    }

    /** @return array{name: string, email: string} */
    public static function parseAddress(string $value): array
    {
        $value = trim(self::decodeMime($value));
        if ($value === '') {
            return ['name' => '', 'email' => ''];
        }

        if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>\s*$/', $value, $m)) {
            return ['name' => trim($m[1]), 'email' => trim($m[2])];
        }

        return ['name' => '', 'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : ''];
    }

    /** @return array<int, array{name: string, email: string}> */
    public static function parseAddressList(string $value): array
    {
        $value = trim(self::decodeMime($value));
        if ($value === '') {
            return [];
        }

        $parts = preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $value) ?: [];
        $addresses = [];

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $address = self::parseAddress($part);
            if ($address['email'] !== '' || $address['name'] !== '') {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    private static function decodeMime(string $value): string
    {
        if ($value === '' || !str_contains($value, '=?')) {
            return $value;
        }

        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded === false ? $value : $decoded;
    }
}
